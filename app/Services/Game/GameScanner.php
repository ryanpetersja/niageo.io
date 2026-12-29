<?php

namespace App\Services\Game;

use App\Models\Client;
use App\Models\GameClientStat;
use App\Models\GameEvent;
use App\Models\GameState;
use App\Models\Invoice;
use App\Models\MonitoredEndpoint;
use App\Models\SubscriptionBill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Turns what is happening in the business into events on the board, and
 * takes events off it when the world has fixed them (docs/game.md, section 4).
 * Runs hourly (game:scan) and from the "Scan now" button. Never makes a second
 * open event for the same source.
 */
class GameScanner
{
    public function scan(): array
    {
        $state = GameState::current();
        $counts = ['created' => 0, 'resolved' => 0];

        $counts['resolved'] += $this->resolveWhatTheWorldFixed();

        SubscriptionBill::active()->unpaid()->get()->each->refreshStatus();

        $counts['created'] += $this->overdueInvoices();
        $counts['created'] += $this->invoicesDueSoon();
        $counts['created'] += $this->staleDrafts();
        $counts['created'] += $this->billsDue();
        $counts['created'] += $this->monitorsDown();
        $counts['created'] += $this->quietClients($state);

        $this->expireOld();
        $this->streak($state);
        if (! $state->last_scanned_at || ! $state->last_scanned_at->isToday()) {
            $this->decayRelationships($state);
        }
        $state->last_scanned_at = now();
        $state->save();

        return $counts;
    }

    /* ---- generators ---- */

    private function overdueInvoices(): int
    {
        $n = 0;
        foreach (Invoice::with('client')->where('status', 'overdue')->get() as $invoice) {
            $days = (int) $invoice->due_date->diffInDays(now());
            $due = (float) $invoice->balance_due;
            $n += $this->open('invoice_overdue', $invoice, [
                'client_id' => $invoice->client_id,
                'severity' => ($days > 30 || $due >= 1000) ? 'high' : 'medium',
                'title' => "{$invoice->invoice_number} is {$days} ".($days === 1 ? 'day' : 'days').' overdue',
                'summary' => "{$invoice->client->company_name} owes \$".number_format($due, 2)." on {$invoice->invoice_number}".($invoice->title ? " ({$invoice->title})" : '').', due '.$invoice->due_date->format('M j').'.',
                'value' => $due,
                'due_at' => now()->addDays(2),
            ]);
        }

        return $n;
    }

    private function invoicesDueSoon(): int
    {
        $n = 0;
        $invoices = Invoice::with('client')->where('status', 'sent')
            ->whereDate('due_date', '>=', now()->toDateString())
            ->whereDate('due_date', '<=', now()->addDays(3)->toDateString())->get();
        foreach ($invoices as $invoice) {
            $n += $this->open('invoice_due_soon', $invoice, [
                'client_id' => $invoice->client_id,
                'severity' => 'low',
                'title' => "{$invoice->invoice_number} is due ".($invoice->due_date->isToday() ? 'today' : $invoice->due_date->format('D M j')),
                'summary' => "\$".number_format((float) $invoice->balance_due, 2)." from {$invoice->client->company_name}.",
                'value' => (float) $invoice->balance_due,
                'due_at' => $invoice->due_date->copy()->endOfDay(),
            ]);
        }

        return $n;
    }

    private function staleDrafts(): int
    {
        $n = 0;
        $drafts = Invoice::with('client')->where('status', 'draft')->where('created_at', '<', now()->subDays(7))->get();
        foreach ($drafts as $invoice) {
            $n += $this->open('invoice_draft_stale', $invoice, [
                'client_id' => $invoice->client_id,
                'severity' => 'info',
                'title' => "Draft {$invoice->invoice_number} has waited ".$invoice->created_at->diffInDays(now()).' days',
                'summary' => "\$".number_format((float) $invoice->total, 2)." for {$invoice->client->company_name} is written but not sent.",
                'value' => (float) $invoice->total,
                'due_at' => now()->addDays(7),
            ]);
        }

        return $n;
    }

    private function billsDue(): int
    {
        $n = 0;
        foreach (SubscriptionBill::active()->whereIn('status', ['due_soon', 'overdue'])->get() as $bill) {
            $overdue = $bill->status === 'overdue';
            $n += $this->open('bill_due', $bill, [
                'severity' => $overdue ? 'high' : 'medium',
                'title' => $bill->service_name.($overdue ? ' is overdue' : ' is due '.$bill->next_due_date->format('D M j')),
                'summary' => '$'.number_format((float) $bill->amount, 2).' '.strtolower($bill->cycle_label).', '.strtolower($bill->category_label).'.',
                'value' => -abs((float) $bill->amount),
                'due_at' => $bill->next_due_date->copy()->endOfDay(),
            ]);
        }

        return $n;
    }

    private function monitorsDown(): int
    {
        $n = 0;
        $endpoints = MonitoredEndpoint::with('client')->where('is_active', true)->whereIn('current_status', ['down', 'degraded'])->get();
        foreach ($endpoints as $endpoint) {
            $down = $endpoint->current_status === 'down';
            $n += $this->open('monitor_down', $endpoint, [
                'client_id' => $endpoint->client_id,
                'severity' => $down ? 'critical' : 'high',
                'title' => $endpoint->name.($down ? ' is down' : ' is slow'),
                'summary' => ($endpoint->client?->company_name ? $endpoint->client->company_name.': ' : '').$endpoint->url
                    .($endpoint->last_error_message ? ' ('.$endpoint->last_error_message.')' : ($endpoint->last_response_time_ms ? ' ('.$endpoint->last_response_time_ms.' ms)' : '')).'.',
                'relationship_delta' => 5,
                'due_at' => now()->addHour(),
            ]);
        }

        return $n;
    }

    private function quietClients(GameState $state): int
    {
        $n = 0;
        $since = now()->subDays($state->decay_days);
        foreach (Client::where('is_active', true)->get() as $client) {
            $stat = GameClientStat::for($client);
            $heard = collect([
                $stat->last_contact_at,
                $client->invoices()->max('created_at'),
                $client->reports()->max('created_at'),
                $client->created_at,
            ])->filter()->map(fn ($d) => Carbon::parse($d))->max();
            if ($heard && $heard->gt($since)) {
                continue;
            }
            $n += $this->open('client_quiet', $client, [
                'client_id' => $client->id,
                'severity' => 'low',
                'title' => "{$client->company_name} has gone quiet",
                'summary' => 'No invoice, report or message in '.($heard ? $heard->diffInDays(now()) : 'over '.$state->decay_days).' days.',
                'relationship_delta' => 8,
                'due_at' => now()->addDays(7),
            ]);
        }

        return $n;
    }

    /* ---- housekeeping ---- */

    private function resolveWhatTheWorldFixed(): int
    {
        $n = 0;
        $events = GameEvent::open()->whereNotNull('source_type')->with('source')->get();
        foreach ($events as $event) {
            $source = $event->source;
            $fixed = match ($event->type) {
                'invoice_overdue' => ! $source || $source->status !== 'overdue',
                'invoice_due_soon' => ! $source || $source->status !== 'sent' || $source->due_date->lt(now()->startOfDay()),
                'invoice_draft_stale' => ! $source || $source->status !== 'draft',
                'bill_due' => ! $source || ! $source->is_active || ! in_array($source->status, ['due_soon', 'overdue'], true),
                'monitor_down' => ! $source || ! $source->is_active || ! in_array($source->current_status, ['down', 'degraded'], true),
                'client_quiet' => $source instanceof Client && (GameClientStat::for($source)->last_contact_at?->gt($event->created_at) ?? false),
                default => false,
            };
            if ($fixed) {
                $event->update([
                    'status' => GameEvent::STATUS_RESOLVED,
                    'resolved_at' => now(),
                    'meta' => array_merge((array) $event->meta, ['resolved_by' => 'world']),
                ]);
                $n++;
            }
        }

        return $n;
    }

    /** Hand-logged requests nobody touched for a month leave the board quietly. */
    private function expireOld(): void
    {
        GameEvent::open()->whereNull('source_type')->where('created_at', '<', now()->subDays(30))
            ->update(['status' => GameEvent::STATUS_EXPIRED, 'resolved_at' => now()]);
    }

    private function streak(GameState $state): void
    {
        $today = now()->startOfDay();
        $lastCleared = $state->last_cleared_on?->copy()->startOfDay();
        $clear = ! GameEvent::onTheBoard()->whereNotNull('due_at')->where('due_at', '<', now())->exists();

        if ($clear) {
            if (! $lastCleared || $lastCleared->lt($today)) {
                $state->streak_days = $lastCleared && $lastCleared->eq($today->copy()->subDay()) ? $state->streak_days + 1 : 1;
                $state->best_streak = max($state->best_streak, $state->streak_days);
                $state->last_cleared_on = $today;
            }
        } elseif ($lastCleared && $lastCleared->lt($today->copy()->subDay())) {
            $state->streak_days = 0;
        }
    }

    private function decayRelationships(GameState $state): void
    {
        $cutoff = now()->subDays($state->decay_days);
        GameClientStat::where('relationship_score', '>', GameClientStat::MIN_SCORE)
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_contact_at')->orWhere('last_contact_at', '<', $cutoff);
            })
            ->whereHas('client', fn ($q) => $q->where('is_active', true))
            ->where('created_at', '<', $cutoff)
            ->decrement('relationship_score');
    }

    /** Makes the event unless an open one already points at this source. */
    private function open(string $type, Model $source, array $attributes): int
    {
        $exists = GameEvent::open()->where('type', $type)
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->exists();
        if ($exists) {
            return 0;
        }

        GameEvent::create(array_merge([
            'type' => $type,
            'status' => GameEvent::STATUS_OPEN,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'options' => GameOptions::for($type),
        ], $attributes));

        return 1;
    }
}
