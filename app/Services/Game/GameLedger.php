<?php

namespace App\Services\Game;

use App\Models\GameLedgerEntry;
use App\Models\GameState;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SubscriptionBill;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The Treasury (docs/game.md): the opening balance plus every real payment
 * received minus every bill paid, from the ledger rows dated on or after the
 * opening date.
 */
class GameLedger
{
    public function balance(?GameState $state = null): float
    {
        $state = $state ?? GameState::current();

        return (float) $state->opening_balance + (float) GameLedgerEntry::since($state->opening_balance_at)->sum('amount');
    }

    /** This month's money in, money out and net, as positive figures. */
    public function month(?Carbon $month = null): array
    {
        $month = ($month ?? now())->copy();
        $rows = GameLedgerEntry::whereBetween('entry_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->select('kind', DB::raw('SUM(amount) as total'))
            ->groupBy('kind')
            ->pluck('total', 'kind');

        $income = (float) ($rows[GameLedgerEntry::KIND_INCOME] ?? 0);
        $expenses = abs((float) ($rows[GameLedgerEntry::KIND_EXPENSE] ?? 0));
        $adjustments = (float) ($rows[GameLedgerEntry::KIND_ADJUSTMENT] ?? 0);

        return [
            'income' => $income,
            'expenses' => $expenses,
            'adjustments' => $adjustments,
            'net' => $income - $expenses + $adjustments,
        ];
    }

    /** Money on sent or overdue invoices due within the window (overdue counts). */
    public function expectedIn(int $days = 30): float
    {
        return (float) Invoice::whereIn('status', ['sent', 'overdue'])
            ->whereDate('due_date', '<=', now()->addDays($days)->toDateString())
            ->sum(DB::raw('total - amount_paid'));
    }

    /** Subscription bills due within the window that are not paid yet. */
    public function billsAhead(int $days = 30): float
    {
        return (float) SubscriptionBill::active()->unpaid()
            ->whereDate('next_due_date', '<=', now()->addDays($days)->toDateString())
            ->sum('amount');
    }

    public function recordPayment(Payment $payment): ?GameLedgerEntry
    {
        $invoice = $payment->invoice;
        if (! $invoice || (float) $payment->amount == 0.0) {
            return null;
        }

        return GameLedgerEntry::firstOrCreate(['source_key' => 'payment:'.$payment->id], [
            'kind' => GameLedgerEntry::KIND_INCOME,
            'amount' => abs((float) $payment->amount),
            'entry_date' => $payment->payment_date ?? now(),
            'memo' => 'Payment on '.$invoice->invoice_number,
            'category' => 'invoice',
            'client_id' => $invoice->client_id,
            'source_type' => Payment::class,
            'source_id' => $payment->id,
            'created_by' => $payment->recorded_by,
        ]);
    }

    public function forgetPayment(Payment $payment): void
    {
        GameLedgerEntry::where('source_key', 'payment:'.$payment->id)->delete();
    }

    /** One expense per time a bill is marked paid, keyed by the moment it was paid. */
    public function recordBillPayment(SubscriptionBill $bill): ?GameLedgerEntry
    {
        if (! $bill->last_paid_at || (float) $bill->amount == 0.0) {
            return null;
        }
        $paidAt = Carbon::parse($bill->last_paid_at);

        return GameLedgerEntry::firstOrCreate(['source_key' => 'bill:'.$bill->id.':'.$paidAt->format('YmdHis')], [
            'kind' => GameLedgerEntry::KIND_EXPENSE,
            'amount' => -abs((float) $bill->amount),
            'entry_date' => $paidAt,
            'memo' => $bill->service_name.' ('.$bill->cycle_label.')',
            'category' => $bill->category,
            'source_type' => SubscriptionBill::class,
            'source_id' => $bill->id,
        ]);
    }

    /** A row written by hand: income or an expense the app did not see, or a correction. */
    public function addManual(array $data, ?User $by = null): GameLedgerEntry
    {
        $kind = $data['kind'];
        $amount = (float) $data['amount'];
        if ($kind === GameLedgerEntry::KIND_INCOME) {
            $amount = abs($amount);
        } elseif ($kind === GameLedgerEntry::KIND_EXPENSE) {
            $amount = -abs($amount);
        }

        return GameLedgerEntry::create([
            'kind' => $kind,
            'amount' => $amount,
            'entry_date' => $data['entry_date'] ?? now(),
            'memo' => $data['memo'] ?? null,
            'category' => $data['category'] ?? null,
            'client_id' => $data['client_id'] ?? null,
            'created_by' => $by?->id,
        ]);
    }

    /**
     * The newest rows first, each with the balance after it. Rows before the
     * opening date are shown but do not count.
     */
    public function statement(?GameState $state = null, int $limit = 200): array
    {
        $state = $state ?? GameState::current();
        $rows = GameLedgerEntry::with(['client', 'creator'])->orderByDesc('entry_date')->orderByDesc('id')->limit($limit)->get();
        $running = $this->balance($state);
        $from = $state->opening_balance_at;

        return $rows->map(function (GameLedgerEntry $row) use (&$running, $from) {
            $counts = ! $from || $row->entry_date->gte($from);
            $row->setAttribute('counts', $counts);
            $row->setAttribute('balance_after', $running);
            if ($counts) {
                $running -= (float) $row->amount;
            }

            return $row;
        })->all();
    }

    /** Fills the ledger from payments and bill payments the app already holds. Safe to run again. */
    public function backfill(): int
    {
        $n = 0;
        Payment::with('invoice')->orderBy('id')->chunk(200, function ($payments) use (&$n) {
            foreach ($payments as $payment) {
                if ($this->recordPayment($payment)?->wasRecentlyCreated) {
                    $n++;
                }
            }
        });
        foreach (SubscriptionBill::whereNotNull('last_paid_at')->get() as $bill) {
            if ($this->recordBillPayment($bill)?->wasRecentlyCreated) {
                $n++;
            }
        }

        return $n;
    }
}
