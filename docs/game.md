# The Game: NiageoOps as a business game played with real money

The whole operation, seen as a game you are trying to win. Every number in it
is real: the balance is your money, the events are your clients, servers and
bills, and the moves you choose are carried out for real by Claude or by the
app. Nothing is simulated. The game is a lens on the business, and a way to
act on it in one or two taps.

## 1. The loop

1. **Something happens.** An invoice goes overdue, a bill is due, a server goes
   down, a client has gone quiet, a client asks for something (logged by hand
   now, read from email and WhatsApp in Phase 2).
2. **It becomes an event** in the feed, with a dollar value (money in, or a
   cost) or a relationship value (goodwill that pays later), and a few
   responses to choose from.
3. **You choose a response.** Some take effect at once (mark a bill paid,
   snooze, acknowledge). Where the response is a message to the client, Claude
   writes it from the event, the client, your branding and the stance you
   picked; you see it, change anything, and send. Optionally it sends itself.
4. **The world updates.** The balance moves when money really moves, the
   client's relationship score moves with how you treated them, you earn XP,
   and the streak counts the days you kept the board clear.

## 2. Vocabulary (in the UI)

| In the game | In the business |
| --- | --- |
| Treasury | Opening balance plus every payment received minus every bill paid, from the ledger |
| Your move | An open event waiting for a response |
| Move | The response you chose, and what was done about it |
| Relationship | A 0 to 100 score per client, with Bronze, Silver, Gold and Platinum levels |
| XP and level | Points for every event resolved, more for money and for urgency |
| Streak | Consecutive days ending with no overdue move on the board |
| Infrastructure | Uptime monitors today; Forge servers and DigitalOcean droplets in Phase 3 |

## 3. Data model

All tables are prefixed `game_` so the game stays an optional layer on top of
the existing modules.

- `game_states` (one row): `opening_balance`, `opening_balance_at`,
  `currency`, `auto_send_emails`, `decay_days`, `monthly_target`, `xp`,
  `streak_days`, `best_streak`, `last_cleared_on`, `last_scanned_at`.
- `game_ledger_entries`: `kind` (income, expense, adjustment), `amount`
  (always positive, the kind gives the sign), `entry_date`, `memo`,
  `category`, `client_id`, `source_type`, `source_id`, `source_key` (unique,
  so a payment or a bill is never counted twice), `created_by`.
  Income rows are written when a payment is recorded; expense rows when a
  subscription bill is marked paid; adjustments by hand (bank fees, salaries,
  anything the app does not see).
- `game_events`: `type`, `status` (open, resolved, dismissed, expired),
  `severity` (info, low, medium, high, critical), `title`, `summary`,
  `client_id`, `source_type`, `source_id`, `value` (signed money),
  `relationship_delta` (what handling it well is worth), `options` (JSON),
  `chosen_option`, `snoozed_until`, `due_at`, `resolved_at`, `meta`.
- `game_actions`: one per response chosen: `game_event_id`, `option_key`,
  `kind` (email, mark_paid, snooze, dismiss, note, link), `status` (draft,
  sent, done, failed, cancelled), `to_email`, `to_name`, `subject`, `body`,
  `ai_meta`, `points`, `relationship_delta`, `performed_by`, `performed_at`.
- `game_client_stats`: per client: `relationship_score`, `last_contact_at`,
  `moves`, `goodwill_moves`.

## 4. Events the scanner makes (Phase 1)

`php artisan game:scan` runs hourly. It never makes a second open event for
the same source, and it resolves an event by itself when the world fixed it
(the invoice was paid, the server came back).

| Type | When | Value | Responses |
| --- | --- | --- | --- |
| `invoice_overdue` | An invoice is overdue | + balance due | Friendly reminder (email), Firm notice (email, costs relationship), Offer a payment plan (email), Snooze 7 days |
| `invoice_due_soon` | A sent invoice is due within 3 days | + balance due | Heads-up email, Wait |
| `invoice_draft_stale` | A draft is older than 7 days | + total | Open it to send, Cancel it, Keep it |
| `bill_due` | A subscription bill is due within 7 days or overdue | − amount | Mark paid (writes the expense), Snooze 3 days, Stop the service |
| `monitor_down` | An endpoint is down or degraded | relationship | Tell the client (email, earns relationship), Open the monitor, Acknowledge |
| `client_quiet` | No invoice, report or move for an active client in `decay_days` | relationship | Check in (email), Propose a maintenance bundle (email), Not now |
| `client_request` | Logged by hand (Phase 1), or read from email and WhatsApp (Phase 2) | + estimate, or relationship | Accept and quote (email), Ask what they need (email), Do it as goodwill (email, earns relationship), Decline politely (email) |

## 5. How Claude carries out a move

`App\Services\Game\GameResponder` builds one prompt from: the company
branding (name, phone, email, website), the client and contact, the event
(type, summary, the invoice or monitor behind it), and the response's
intent and tone. Claude answers with JSON `{subject, body}`. The draft is
saved on the action and shown on the move page, where the recipient, subject
and body can be changed, re-drafted with an instruction, or cancelled. Send
posts it through the app's mailer, from the branding address, and logs the
move. With `auto_send_emails` on, a drafted email goes straight out.

Every Claude call goes through `ClaudeService::send()` under the feature
`game`, so it is counted and budgeted with the rest of the AI usage.

Nothing financial is done by the AI on its own: the AI writes and sends
messages; money is only ever recorded (a payment, a bill marked paid) by a
person's tap, and invoices are created in the Invoices module as today.

## 6. Scoring

- Resolving an event: 5 (info), 10 (low), 20 (medium), 35 (high), 50
  (critical) XP, plus 1 XP per $50 of positive value, up to 100.
- Level is `floor(sqrt(xp / 100)) + 1`.
- Relationship starts at 60. Telling a client about an incident +5, a check-in
  +8, goodwill work +10, a firm notice −3, and −1 a day after `decay_days`
  with no contact, never below 10. Platinum at 85, Gold at 70, Silver at 50,
  otherwise Bronze.
- Streak: the daily scan adds a day when no open event is past its `due_at`,
  and resets it otherwise.

## 7. Screens

- **/game**: level and XP bar, streak, Treasury (balance, this month's income
  against expenses, money expected in 30 days, bills ahead), Your move (the
  open events with their responses as buttons), Relationships, Infrastructure
  (monitors and bills), Recent moves, and a "Log a client request" form.
- **/game/events/{event}**: the event with its context and responses.
- **/game/actions/{action}**: the drafted message, editable, with Send,
  Re-draft and Cancel.
- **/game/ledger**: every ledger row, the running balance, and a form for
  adjustments.
- **/game/settings** (admins): opening balance and its date, auto-send,
  decay days, monthly target.

## 8. Phases

**Phase 1 (this build).** The tables above, the scanner, the seven event
types with by-hand client requests, Claude-drafted and sent emails, the
ledger with payment and bill hooks, scoring, and the five screens.

**Phase 2: the inbox.** A daily read of email and WhatsApp that turns new
requests into `client_request` events, each triaged by Claude (what is
asked, which client, a dollar estimate or a relationship value, suggested
responses).
- Email: the app polls one mailbox over IMAP (`MAIL_INBOX_HOST`,
  `MAIL_INBOX_USERNAME`, `MAIL_INBOX_PASSWORD`, `MAIL_INBOX_FOLDER`) and maps
  the sender to a client contact. Replies to a game email thread attach to
  the same event.
- WhatsApp: the WhatsApp Business Cloud API posts incoming messages to
  `/webhooks/whatsapp` (`WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`,
  `WHATSAPP_VERIFY_TOKEN`), matched to a contact by phone. Sending a reply
  through WhatsApp needs an approved template outside the 24-hour window.
  This needs a Meta Business account with the number registered; a personal
  WhatsApp number cannot be read by an app.

**Phase 3: infrastructure and spend.** Forge (`FORGE_API_TOKEN`): servers,
sites, last deployment, with a failed deployment or an unreachable server as
an event. DigitalOcean (`DO_API_TOKEN`): droplet status and the account's
balance and invoices, written to the ledger as expenses automatically.
SendGrid has no billing API, so its bill stays a subscription entered by
hand; its stats API can show sends against the plan's limit. Google
Workspace is manual too.

**Phase 4: the phone.** The game screens in the Flutter app, with
notifications when a high or critical event appears.

## 9. Artwork

No artwork ships with Phase 1. The screens use the design system's colours
and type and show a plain placeholder wherever a picture is meant to go.
Drop the images below into `public/img/game/` with these exact names and
they appear with no code change:

| File | Size | Where |
| --- | --- | --- |
| `badge-bronze.png`, `badge-silver.png`, `badge-gold.png`, `badge-platinum.png` | 256 × 256, transparent | Relationship levels and the player level |
| `treasury.png` | 1600 × 600 | Behind the Treasury card |
| `event-money.png`, `event-relationship.png`, `event-infra.png`, `event-bill.png` | 128 × 128, transparent | Event cards by kind |
| `board-clear.png` | 800 × 600 | The empty feed |

## 10. Deploying Phase 1

Nothing new goes in `.env`: the game uses the Anthropic key and the mailer
the app already has. The deploy runs the migration as usual. Then, once:

```bash
php artisan game:scan --backfill
```

`--backfill` writes the payments and bill payments already on record into
the ledger (older rows than the opening date are kept but do not count), and
the scan fills the board. The scheduler the app already runs for uptime
checks runs `game:scan` every hour from then on. Set the opening balance
under Game, Settings.

## 11. Acceptance criteria (Phase 1)

- The balance equals the opening balance plus income minus expenses from
  ledger rows dated on or after the opening date, and recording a payment or
  marking a bill paid changes it without a manual step.
- Running the scan twice makes no duplicate open events; paying an invoice
  resolves its events on the next scan.
- Choosing an email response produces a draft that names the client and the
  matter; sending it emails the contact from the branding address, marks the
  event resolved, and awards the XP and relationship change shown on the
  option.
- Mark paid on a bill event records the expense and advances the bill's next
  due date exactly as the Subscriptions page does.
- Settings are admin-only; everything else is for any signed-in user.
- Every page works at 390 px wide with no horizontal scrolling.
