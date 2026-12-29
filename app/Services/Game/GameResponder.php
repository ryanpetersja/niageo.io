<?php

namespace App\Services\Game;

use App\Mail\GameMoveMail;
use App\Models\ActivityLog;
use App\Models\BrandingSetting;
use App\Models\GameAction;
use App\Models\GameClientStat;
use App\Models\GameEvent;
use App\Models\GameState;
use App\Models\Invoice;
use App\Models\MonitoredEndpoint;
use App\Models\SubscriptionBill;
use App\Models\User;
use App\Services\ClaudeService;
use App\Services\InvoiceService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carries out the move chosen for an event (docs/game.md, section 5).
 *
 * Immediate moves (mark a bill paid, snooze, acknowledge, dismiss) happen
 * here. An email move is drafted by Claude from the event, the client, the
 * branding and the option's stance, then shown for a look before it is sent,
 * or sent at once when auto-send is on. Money is never moved by the AI.
 */
class GameResponder
{
    public const FEATURE = 'game';

    public function __construct(
        private ClaudeService $claude,
        private InvoiceService $invoices,
    ) {}

    /** @throws ValidationException when the option is not one this event offers */
    public function respond(GameEvent $event, string $optionKey, ?User $user = null): GameAction
    {
        $option = GameOptions::find($event, $optionKey);
        if (! $option || ! $event->isOpen()) {
            throw ValidationException::withMessages(['option' => 'That move is not available for this event.']);
        }

        $contact = $event->client?->primaryContact();
        $action = GameAction::create([
            'game_event_id' => $event->id,
            'option_key' => $optionKey,
            'kind' => $option['kind'],
            'status' => GameAction::STATUS_DRAFT,
            'to_email' => $contact?->email ?: $event->client?->billing_email,
            'to_name' => $contact?->name ?: $event->client?->company_name,
            'points' => (int) ($option['points'] ?? 0),
            'relationship_delta' => (int) ($option['relationship'] ?? 0),
            'performed_by' => $user?->id,
        ]);

        switch ($option['kind']) {
            case GameAction::KIND_EMAIL:
                $this->draft($action);
                if (GameState::current()->auto_send_emails && $action->to_email) {
                    $this->send($action, $user);
                }
                break;

            case GameAction::KIND_SNOOZE:
                $event->update(['snoozed_until' => now()->addDays((int) ($option['snooze_days'] ?? 7))]);
                $action->update(['status' => GameAction::STATUS_DONE, 'performed_at' => now()]);
                break;

            case GameAction::KIND_DISMISS:
                $event->update(['status' => GameEvent::STATUS_DISMISSED, 'resolved_at' => now(), 'chosen_option' => $optionKey]);
                $action->update(['status' => GameAction::STATUS_DONE, 'performed_at' => now()]);
                break;

            case GameAction::KIND_MARK_PAID:
                $bill = $event->source;
                if (! $bill instanceof SubscriptionBill) {
                    throw ValidationException::withMessages(['option' => 'This event is not tied to a bill any more.']);
                }
                $bill->markAsPaid();
                $bill->advanceBillingCycle();
                $this->complete($action, $user, 'Marked '.$bill->service_name.' paid: $'.number_format((float) $bill->amount, 2));
                break;

            case GameAction::KIND_STOP_SERVICE:
                $bill = $event->source;
                if ($bill instanceof SubscriptionBill) {
                    $bill->update(['is_active' => false]);
                }
                $this->complete($action, $user, 'Stopped the service');
                break;

            case GameAction::KIND_CANCEL_INVOICE:
                $invoice = $event->source;
                if ($invoice instanceof Invoice && $invoice->status === 'draft') {
                    $this->invoices->transition($invoice, 'cancelled', 'Cancelled from the game');
                }
                $this->complete($action, $user, 'Cancelled the draft');
                break;

            case GameAction::KIND_NOTE:
            default:
                $this->complete($action, $user, $option['label']);
        }

        return $action->refresh();
    }

    /** Where a "link" move goes. */
    public function linkFor(GameEvent $event): ?string
    {
        $source = $event->source;

        return match (true) {
            $source instanceof Invoice => route('invoices.show', $source),
            $source instanceof MonitoredEndpoint => route('uptime.show', $source),
            $source instanceof SubscriptionBill => route('subscriptions.index'),
            default => null,
        };
    }

    /** Writes (or rewrites) the email for an action. Falls back to the option's plain text if the AI is unavailable. */
    public function draft(GameAction $action, ?string $instruction = null): GameAction
    {
        $event = $action->event;
        $option = GameOptions::find($event, $action->option_key) ?? [];
        $branding = BrandingSetting::getSettings();
        $client = $event->client;
        $contactName = $action->to_name ?: $client?->company_name ?: 'there';
        $firstName = Str::of($contactName)->before(' ')->toString() ?: $contactName;

        $context = $this->context($event);
        $system = "You write short emails from {$branding->company_name}, a software company, to its clients. "
            .'Plain text only: no markdown, no bullet symbols, no placeholders in square brackets. '
            .'Between 70 and 160 words. Open with a greeting that uses the first name given. Do not include a signature block; it is added afterwards. '
            .'Answer with JSON only, in this exact shape: {"subject": "...", "body": "..."}';

        $user = "Write the email.\n\nStance: ".($option['intent'] ?? 'Reply helpfully.')."\nTone: ".($option['tone'] ?? 'warm')
            ."\nRecipient first name: {$firstName}\nClient company: ".($client?->company_name ?? 'the client')
            ."\n\nWhat happened:\n{$context}";
        if ($instruction) {
            $user .= "\n\nThe previous draft was:\nSubject: {$action->subject}\n{$action->body}\n\nRewrite it with this change: {$instruction}";
        }

        $meta = ['tone' => $option['tone'] ?? null, 'instruction' => $instruction];
        try {
            $response = $this->claude->send([
                'model' => config('services.anthropic.model', 'claude-sonnet-4-5-20250929'),
                'max_tokens' => 800,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
            ], 60, self::FEATURE);
            $text = collect($response['content'] ?? [])->where('type', 'text')->pluck('text')->implode("\n");
            $parsed = $this->parseJson($text);
            $subject = trim((string) ($parsed['subject'] ?? ''));
            $body = trim((string) ($parsed['body'] ?? ''));
            if ($subject === '' || $body === '') {
                throw new \RuntimeException('The AI answer had no subject or body.');
            }
            $meta += ['source' => 'claude', 'model' => $response['model'] ?? null, 'usage' => $response['usage'] ?? null];
        } catch (\Throwable $e) {
            Log::warning('Game email draft fell back to the template: '.$e->getMessage(), ['action' => $action->id]);
            $subject = $this->fallbackSubject($event);
            $body = "Hi {$firstName},\n\n".$this->fill((string) ($option['fallback'] ?? 'Thank you for your patience; we will be in touch shortly.'), $event);
            $meta += ['source' => 'template', 'error' => $e->getMessage()];
        }

        $action->update([
            'subject' => $subject,
            'body' => rtrim($body)."\n\n".$this->signature($branding),
            'ai_meta' => $meta,
        ]);

        return $action;
    }

    /** Sends the drafted email, resolves the event and awards the move. */
    public function send(GameAction $action, ?User $user = null): GameAction
    {
        if (! $action->isDraft() || $action->kind !== GameAction::KIND_EMAIL) {
            throw ValidationException::withMessages(['action' => 'This move has already been carried out.']);
        }
        if (! $action->to_email || ! filter_var($action->to_email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['to_email' => 'Add the address this should go to.']);
        }
        if (trim((string) $action->subject) === '' || trim((string) $action->body) === '') {
            throw ValidationException::withMessages(['body' => 'The email needs a subject and a body.']);
        }

        $branding = BrandingSetting::getSettings();
        try {
            Mail::to($action->to_email, $action->to_name)->send(new GameMoveMail($action, $branding));
        } catch (\Throwable $e) {
            $action->update(['status' => GameAction::STATUS_FAILED, 'error' => $e->getMessage()]);
            Log::error('Game email failed to send', ['action' => $action->id, 'error' => $e->getMessage()]);
            throw ValidationException::withMessages(['action' => 'The email could not be sent: '.$e->getMessage()]);
        }

        $this->complete($action, $user, 'Emailed '.$action->to_email.': '.$action->subject, GameAction::STATUS_SENT);

        return $action;
    }

    public function cancel(GameAction $action): void
    {
        if ($action->isDraft()) {
            $action->update(['status' => GameAction::STATUS_CANCELLED]);
        }
    }

    /** Marks the move done, resolves its event and pays out XP and relationship. */
    private function complete(GameAction $action, ?User $user, string $description, string $status = GameAction::STATUS_DONE): void
    {
        $event = $action->event;
        $option = GameOptions::find($event, $action->option_key) ?? [];
        $points = GameScoring::pointsFor($action->points, $event);

        $action->update([
            'status' => $status,
            'points' => $points,
            'performed_by' => $user?->id ?? $action->performed_by,
            'performed_at' => now(),
        ]);
        $event->update([
            'status' => GameEvent::STATUS_RESOLVED,
            'chosen_option' => $action->option_key,
            'resolved_at' => now(),
            'snoozed_until' => null,
        ]);

        $state = GameState::current();
        $state->increment('xp', $points);

        if ($event->client_id) {
            $stat = GameClientStat::for($event->client_id);
            $stat->moves++;
            if (! empty($option['goodwill'])) {
                $stat->goodwill_moves++;
            }
            $stat->adjust($action->relationship_delta, contact: $action->kind === GameAction::KIND_EMAIL);
        }

        ActivityLog::create([
            'user_id' => $user?->id,
            'action' => 'game.move',
            'subject_type' => GameEvent::class,
            'subject_id' => $event->id,
            'description' => $description,
            'properties' => ['option' => $action->option_key, 'points' => $points, 'relationship' => $action->relationship_delta],
        ]);
    }

    /* ---- helpers ---- */

    private function context(GameEvent $event): string
    {
        $lines = ["Event: {$event->title}"];
        if ($event->summary) {
            $lines[] = $event->summary;
        }
        $source = $event->source;
        if ($source instanceof Invoice) {
            $lines[] = "Invoice {$source->invoice_number}".($source->title ? " ({$source->title})" : '').': total $'.number_format((float) $source->total, 2)
                .', balance due $'.number_format((float) $source->balance_due, 2).', due '.$source->due_date->format('F j, Y').', status '.$source->status.'.';
        } elseif ($source instanceof MonitoredEndpoint) {
            $lines[] = "Website: {$source->name} ({$source->url}), currently {$source->current_status}"
                .($source->last_checked_at ? ', last checked '.$source->last_checked_at->diffForHumans() : '').'.';
        }
        if ($event->type === 'client_request' && ! empty($event->meta['notes'])) {
            $lines[] = 'Request details: '.$event->meta['notes'];
        }
        if ($event->value !== null && (float) $event->value > 0 && $event->type === 'client_request') {
            $lines[] = 'Estimated value to us: $'.number_format((float) $event->value, 2).' (do not quote this figure).';
        }

        return implode("\n", $lines);
    }

    private function fallbackSubject(GameEvent $event): string
    {
        $source = $event->source;

        return match ($event->type) {
            'invoice_overdue', 'invoice_due_soon' => 'Invoice '.($source?->invoice_number ?? '').' from '.BrandingSetting::getSettings()->company_name,
            'monitor_down' => 'A note about '.($source?->name ?? 'your website'),
            'client_quiet' => 'Checking in',
            'client_request' => 'Re: '.$event->title,
            default => $event->title,
        };
    }

    private function fill(string $template, GameEvent $event): string
    {
        $source = $event->source;

        return strtr($template, [
            '{invoice}' => $source instanceof Invoice ? $source->invoice_number : 'the invoice',
            '{amount}' => $source instanceof Invoice ? '$'.number_format((float) $source->balance_due, 2) : ($event->value ? '$'.number_format(abs((float) $event->value), 2) : 'the balance'),
            '{due}' => $source instanceof Invoice ? $source->due_date->format('F j') : 'the due date',
            '{monitor}' => $source instanceof MonitoredEndpoint ? $source->name : 'your website',
            '{title}' => $event->title,
            '{client}' => $event->client?->company_name ?? 'you',
        ]);
    }

    private function signature(BrandingSetting $branding): string
    {
        return collect(['Best regards,', $branding->company_name, $branding->phone, $branding->email, $branding->website])
            ->filter()->implode("\n");
    }

    private function parseJson(string $text): array
    {
        $text = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($text)));
        $decoded = json_decode($text, true);
        if (! is_array($decoded) && preg_match('/\{.*\}/s', $text, $m)) {
            $decoded = json_decode($m[0], true);
        }

        return is_array($decoded) ? $decoded : [];
    }
}
