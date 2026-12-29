<?php

namespace App\Services\Game;

use App\Models\GameAction;
use App\Models\GameEvent;

/**
 * The responses each kind of event offers (docs/game.md, section 4).
 *
 * An option carries what it does (kind), what it is worth (points and the
 * relationship change), and, for emails, the stance Claude writes from and a
 * plain fallback used when the AI is unavailable. `card` says whether it is
 * offered on the feed card or only on the event's own page.
 */
class GameOptions
{
    public static function for(string $type): array
    {
        return match ($type) {
            'invoice_overdue' => [
                self::email('remind_friendly', 'Friendly reminder', 'A warm nudge that assumes good faith.', 20, 0, 'warm',
                    'Remind the client that the invoice is past its due date, assume it slipped their mind, say how to pay, and offer to resend the PDF.',
                    'This is a friendly reminder that invoice {invoice} for {amount} was due on {due}. If it has already been paid, please ignore this note; otherwise we would appreciate payment at your earliest convenience. Let us know if you need the invoice resent.'),
                self::email('remind_firm', 'Firm notice', 'Courteous but clear: a date is needed. Costs a little relationship.', 20, -3, 'firm',
                    'State plainly that the invoice is overdue, ask for payment or a firm payment date within five business days, and note politely that continued delay may affect the service schedule.',
                    'Invoice {invoice} for {amount} is now overdue (it was due on {due}). Please arrange payment, or let us know by when it will be settled, within the next five business days so we can keep your services on schedule.', ['style' => 'secondary']),
                self::email('payment_plan', 'Offer a payment plan', 'Split the balance into two or three payments.', 25, 2, 'warm',
                    'Acknowledge the balance may be easier in parts, offer to split it into two or three payments over the coming weeks, and ask which arrangement suits them.',
                    'We noticed invoice {invoice} for {amount} is still open. If it would help, we are happy to split it into two or three payments over the coming weeks. Let us know what works and we will set it up.', ['style' => 'secondary']),
                self::snooze('snooze_week', 'Snooze a week', 7),
            ],
            'invoice_due_soon' => [
                self::email('heads_up', 'Send a heads-up', 'A short note that the invoice is coming due.', 10, 1, 'warm',
                    'A brief, friendly note that the invoice is due in a few days, with the amount and date, and thanks in advance.',
                    'Just a quick note that invoice {invoice} for {amount} is due on {due}. Thank you in advance, and let us know if you have any questions.'),
                self::snooze('wait', 'Wait for the due date', 3, 'Nothing to do yet.', 'ghost'),
            ],
            'invoice_draft_stale' => [
                self::link('open_invoice', 'Open it to send', 'The draft is waiting in Invoices.', 'primary'),
                self::make('cancel_invoice', 'Cancel the draft', 'It will not be sent.', GameAction::KIND_CANCEL_INVOICE, 5, 0, ['style' => 'danger', 'card' => true]),
                self::snooze('keep_draft', 'Keep it a week', 7, 'Leave it as a draft.', 'ghost'),
            ],
            'bill_due' => [
                self::make('mark_paid', 'Mark paid', 'Records the expense and moves the next due date on.', GameAction::KIND_MARK_PAID, 15, 0, ['style' => 'primary', 'card' => true]),
                self::snooze('snooze_bill', 'Snooze 3 days', 3),
                self::make('stop_service', 'Stop the service', 'Deactivates the subscription so it stops coming up.', GameAction::KIND_STOP_SERVICE, 5, 0, ['style' => 'danger', 'card' => false]),
            ],
            'monitor_down' => [
                self::email('tell_client', 'Tell the client', 'Get ahead of it: they hear it from you first.', 25, 5, 'calm',
                    'Tell the client proactively that their site is currently affected, that you are already looking into it, and that you will confirm as soon as it is fully restored. No blame, no jargon.',
                    'We want to let you know that {monitor} is currently experiencing an issue. Our team is already looking into it and we will confirm as soon as everything is fully restored. Thank you for your patience.'),
                self::link('open_monitor', 'Open the monitor', 'See the checks and response times.', 'secondary'),
                self::make('acknowledge', 'Acknowledge', 'You know, and you are on it.', GameAction::KIND_NOTE, 10, 0, ['style' => 'ghost', 'card' => true]),
            ],
            'client_quiet' => [
                self::email('check_in', 'Check in', 'A short, genuine hello. No sales pressure.', 15, 8, 'warm',
                    'A short, genuine check-in: ask how things are going, whether anything on their site or systems needs attention, and offer to help. No pitch.',
                    'It has been a little while since we last spoke, so we wanted to check in and see how things are going. If anything on your site or systems needs attention, we are here to help.'),
                self::email('propose_bundle', 'Propose a maintenance bundle', 'Suggest ongoing care for a predictable fee.', 20, 3, 'warm',
                    'Suggest an ongoing maintenance and hosting arrangement in plain terms: regular updates, monitoring and priority support for a predictable fee, and invite a short call. Do not quote a price.',
                    'We have been thinking about how to keep your site running smoothly over the long term. A maintenance and hosting bundle gives you regular updates, monitoring and priority support for one predictable fee. Would you be open to a short call to go over it?', ['style' => 'secondary']),
                self::snooze('not_now', 'Not now', 21, 'Ask again in three weeks.', 'ghost'),
            ],
            'client_request' => [
                self::email('accept_quote', 'Accept and quote', 'Yes, we can do it. A quote or scope follows.', 30, 3, 'confident',
                    'Confirm you can take the request on, restate your understanding of it in one or two sentences, say that a quote or scope document will follow shortly, and give a realistic timeline range.',
                    'Thank you for your request regarding {title}. We can take this on. We will send a quote shortly with the details and a timeline so you know exactly what to expect.'),
                self::email('clarify', 'Ask what they need', 'Three to five crisp questions before quoting.', 10, 1, 'curious',
                    'Thank them, then ask three to five specific questions that would let you scope the request properly. Keep each question to one line.',
                    'Thank you for reaching out about {title}. To scope this properly, could you tell us a little more about what you have in mind, the outcome you are looking for, and when you would like it done?', ['style' => 'secondary']),
                self::email('goodwill', 'Do it as goodwill', 'No charge. Earns a lot of relationship.', 15, 10, 'generous',
                    'Say you will take care of it at no charge as a courtesy, say roughly when it will be done, and keep it short and gracious.',
                    'Thank you for letting us know about {title}. We will take care of this for you at no charge as a courtesy, and we will let you know as soon as it is done.', ['style' => 'secondary', 'goodwill' => true]),
                self::email('decline', 'Decline politely', 'Not something we will do right now.', 10, -2, 'kind',
                    'Decline or defer the request kindly, give one brief reason, and offer an alternative or a later time.',
                    'Thank you for thinking of us for {title}. Unfortunately this is not something we are able to take on at the moment. We would be glad to suggest an alternative or revisit it later in the year.', ['style' => 'ghost', 'card' => false]),
            ],
            default => [],
        };
    }

    /** The move every event allows from its own page. */
    public static function dismiss(): array
    {
        return self::make('dismiss', 'Dismiss', 'Take it off the board without doing anything.', GameAction::KIND_DISMISS, 0, 0, ['style' => 'ghost', 'card' => false]);
    }

    public static function find(GameEvent $event, string $key): ?array
    {
        if ($key === 'dismiss') {
            return self::dismiss();
        }

        return $event->option($key);
    }

    private static function make(string $key, string $label, string $description, string $kind, int $points, int $relationship, array $extra = []): array
    {
        return array_merge([
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'kind' => $kind,
            'points' => $points,
            'relationship' => $relationship,
            'style' => 'secondary',
            'card' => true,
        ], $extra);
    }

    private static function email(string $key, string $label, string $description, int $points, int $relationship, string $tone, string $intent, string $fallback, array $extra = []): array
    {
        return self::make($key, $label, $description, GameAction::KIND_EMAIL, $points, $relationship, array_merge([
            'style' => 'primary',
            'tone' => $tone,
            'intent' => $intent,
            'fallback' => $fallback,
        ], $extra));
    }

    private static function snooze(string $key, string $label, int $days, ?string $description = null, string $style = 'ghost'): array
    {
        return self::make($key, $label, $description ?? "Comes back in {$days} days.", GameAction::KIND_SNOOZE, 0, 0, [
            'style' => $style,
            'snooze_days' => $days,
        ]);
    }

    private static function link(string $key, string $label, string $description, string $style): array
    {
        return self::make($key, $label, $description, GameAction::KIND_LINK, 0, 0, ['style' => $style]);
    }
}
