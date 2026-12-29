<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\GameAction;
use App\Models\GameClientStat;
use App\Models\GameEvent;
use App\Models\GameLedgerEntry;
use App\Models\GameState;
use App\Models\MonitoredEndpoint;
use App\Models\SubscriptionBill;
use App\Services\Game\GameLedger;
use App\Services\Game\GameOptions;
use App\Services\Game\GameResponder;
use App\Services\Game\GameScanner;
use App\Services\UptimeService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The Game (docs/game.md): the board, the moves, the ledger and the settings.
 */
class GameController extends Controller
{
    public function __construct(
        private GameLedger $ledger,
        private GameScanner $scanner,
        private GameResponder $responder,
    ) {}

    public function index(UptimeService $uptime)
    {
        $state = GameState::current();

        $events = GameEvent::onTheBoard()->with(['client', 'source'])->get()
            // Most severe first, then the earliest deadline, then the most money.
            ->sort(fn (GameEvent $a, GameEvent $b) => [$b->severity_rank, $a->due_at?->timestamp ?? PHP_INT_MAX, -abs((float) $a->value)]
                <=> [$a->severity_rank, $b->due_at?->timestamp ?? PHP_INT_MAX, -abs((float) $b->value)])
            ->values();
        $snoozed = GameEvent::open()->where('snoozed_until', '>', now())->count();

        $treasury = [
            'balance' => $this->ledger->balance($state),
            'month' => $this->ledger->month(),
            'expected' => $this->ledger->expectedIn(30),
            'bills' => $this->ledger->billsAhead(30),
        ];

        $relationships = GameClientStat::with('client')
            ->whereHas('client', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('relationship_score')->orderBy('id')->get();

        $infra = [
            'summary' => $uptime->getSummary(),
            'troubled' => MonitoredEndpoint::with('client')->where('is_active', true)->whereIn('current_status', ['down', 'degraded'])->get(),
            'bills' => SubscriptionBill::active()->whereIn('status', ['due_soon', 'overdue'])->orderBy('next_due_date')->get(),
        ];

        $recent = GameAction::with(['event.client', 'performer'])
            ->whereIn('status', [GameAction::STATUS_SENT, GameAction::STATUS_DONE, GameAction::STATUS_FAILED])
            ->orderByDesc('performed_at')->limit(8)->get();

        $clients = Client::where('is_active', true)->orderBy('company_name')->get(['id', 'company_name']);

        return view('game.index', compact('state', 'events', 'snoozed', 'treasury', 'relationships', 'infra', 'recent', 'clients'));
    }

    public function scan()
    {
        $counts = $this->scanner->scan();

        return redirect()->route('game.index')->with('success', "Scan done: {$counts['created']} new on the board, {$counts['resolved']} resolved by themselves.");
    }

    /* ---- events ---- */

    public function showEvent(GameEvent $event)
    {
        $event->load(['client.contacts', 'source', 'actions.performer']);
        $options = collect($event->options)->push(GameOptions::dismiss())->all();
        $link = $this->responder->linkFor($event);

        return view('game.event', compact('event', 'options', 'link'));
    }

    public function storeRequest(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')],
            'title' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'kind' => ['required', Rule::in(['money', 'relationship'])],
            'value' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'severity' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'channel' => ['nullable', Rule::in(['email', 'whatsapp', 'call', 'meeting', 'other'])],
        ]);

        $money = $data['kind'] === 'money';
        $event = GameEvent::create([
            'type' => 'client_request',
            'severity' => $data['severity'] ?? 'medium',
            'title' => $data['title'],
            'summary' => $data['notes'] ? Str::limit(trim($data['notes']), 180) : null,
            'client_id' => $data['client_id'],
            'value' => $money && ! empty($data['value']) ? (float) $data['value'] : null,
            'relationship_delta' => $money ? 3 : 10,
            'options' => GameOptions::for('client_request'),
            'due_at' => now()->addDays(2),
            'meta' => [
                'notes' => $data['notes'] ?? null,
                'channel' => $data['channel'] ?? null,
                'logged_by' => $request->user()->id,
            ],
        ]);

        return redirect()->route('game.events.show', $event)->with('success', 'Logged. Choose your move.');
    }

    public function respond(Request $request, GameEvent $event)
    {
        $data = $request->validate(['option' => ['required', 'string', 'max:40']]);
        $option = GameOptions::find($event, $data['option']);
        abort_unless($option, 404);

        if ($option['kind'] === GameAction::KIND_LINK) {
            $url = $this->responder->linkFor($event);

            return $url ? redirect($url) : back()->with('error', 'There is nothing to open for this event.');
        }

        $action = $this->responder->respond($event, $data['option'], $request->user());

        if ($action->kind === GameAction::KIND_EMAIL) {
            if ($action->status === GameAction::STATUS_SENT) {
                return redirect()->route('game.index')->with('success', "Sent to {$action->to_email}. +{$action->points} XP.");
            }

            return redirect()->route('game.actions.show', $action);
        }
        if ($action->kind === GameAction::KIND_SNOOZE) {
            return redirect()->route('game.index')->with('success', 'Snoozed. It comes back on '.$event->fresh()->snoozed_until->format('M j').'.');
        }
        if ($action->kind === GameAction::KIND_DISMISS) {
            return redirect()->route('game.index')->with('success', 'Taken off the board.');
        }

        return redirect()->route('game.index')->with('success', "{$option['label']}: done. +{$action->points} XP.");
    }

    public function snooze(Request $request, GameEvent $event)
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:60']]);
        abort_unless($event->isOpen(), 404);

        $event->update(['snoozed_until' => now()->addDays((int) $data['days'])]);
        GameAction::create([
            'game_event_id' => $event->id,
            'option_key' => 'snooze',
            'kind' => GameAction::KIND_SNOOZE,
            'status' => GameAction::STATUS_DONE,
            'performed_by' => $request->user()->id,
            'performed_at' => now(),
        ]);

        return redirect()->route('game.index')->with('success', "Snoozed for {$data['days']} ".($data['days'] == 1 ? 'day' : 'days').'.');
    }

    public function dismiss(Request $request, GameEvent $event)
    {
        $this->responder->respond($event, 'dismiss', $request->user());

        return redirect()->route('game.index')->with('success', 'Taken off the board.');
    }

    /* ---- actions (the moves) ---- */

    public function showAction(GameAction $action)
    {
        abort_unless($action->kind === GameAction::KIND_EMAIL, 404);
        $action->load(['event.client.contacts', 'event.source']);

        return view('game.action', compact('action'));
    }

    public function sendAction(Request $request, GameAction $action)
    {
        abort_unless($action->kind === GameAction::KIND_EMAIL && $action->isDraft(), 404);
        $data = $request->validate([
            'to_email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $action->update($data);
        $this->responder->send($action, $request->user());

        return redirect()->route('game.index')->with('success', "Sent to {$action->to_email}. +{$action->points} XP.");
    }

    public function redraftAction(Request $request, GameAction $action)
    {
        abort_unless($action->kind === GameAction::KIND_EMAIL && $action->isDraft(), 404);
        $data = $request->validate(['instruction' => ['nullable', 'string', 'max:500']]);
        $this->responder->draft($action, $data['instruction'] ?? null);

        return redirect()->route('game.actions.show', $action)->with('success', 'Redrafted.');
    }

    public function cancelAction(GameAction $action)
    {
        $this->responder->cancel($action);

        return redirect()->route('game.events.show', $action->game_event_id)->with('success', 'Draft discarded. The event is still on the board.');
    }

    /* ---- ledger ---- */

    public function ledger()
    {
        $state = GameState::current();
        $rows = $this->ledger->statement($state);
        $summary = [
            'balance' => $this->ledger->balance($state),
            'month' => $this->ledger->month(),
        ];
        $clients = Client::orderBy('company_name')->get(['id', 'company_name']);

        return view('game.ledger', compact('state', 'rows', 'summary', 'clients'));
    }

    public function storeLedger(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(GameLedgerEntry::KINDS))],
            'amount' => ['required', 'numeric', 'not_in:0', 'min:-10000000', 'max:10000000'],
            'entry_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:32'],
            'client_id' => ['nullable', Rule::exists('clients', 'id')],
        ]);
        $this->ledger->addManual($data, $request->user());

        return redirect()->route('game.ledger')->with('success', 'Recorded.');
    }

    public function destroyLedger(GameLedgerEntry $entry)
    {
        abort_unless($entry->is_manual, 403, 'Rows the app wrote from a payment or a bill cannot be deleted here.');
        $entry->delete();

        return redirect()->route('game.ledger')->with('success', 'Removed.');
    }

    /* ---- settings ---- */

    public function settings()
    {
        return view('game.settings', ['state' => GameState::current()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'opening_balance' => ['required', 'numeric', 'min:-10000000', 'max:100000000'],
            'opening_balance_at' => ['required', 'date'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'auto_send_emails' => ['nullable', 'boolean'],
            'decay_days' => ['required', 'integer', 'min:7', 'max:365'],
            'monthly_target' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);
        $data['currency'] = strtoupper($data['currency']);
        $data['auto_send_emails'] = $request->boolean('auto_send_emails');
        $data['monthly_target'] = $data['monthly_target'] !== null && $data['monthly_target'] !== '' ? $data['monthly_target'] : null;

        GameState::current()->update($data);

        return redirect()->route('game.settings')->with('success', 'Saved.');
    }
}
