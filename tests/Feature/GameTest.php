<?php

namespace Tests\Feature;

use App\Mail\GameMoveMail;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\GameAction;
use App\Models\GameClientStat;
use App\Models\GameEvent;
use App\Models\GameLedgerEntry;
use App\Models\GameState;
use App\Models\Invoice;
use App\Models\MonitoredEndpoint;
use App\Models\Payment;
use App\Models\SubscriptionBill;
use App\Models\User;
use App\Services\Game\GameLedger;
use App\Services\Game\GameScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The Game (docs/game.md): the ledger follows real money, the scanner puts
 * events on the board once and takes them off when the world fixes them, and
 * a move is carried out, scored and remembered.
 */
class GameTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-29 12:00:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        Config::set('services.anthropic.api_key', 'test-key');
        Config::set('services.anthropic.model', 'claude-test');
    }

    /* ---- fixtures ---- */

    private function client(array $attrs = []): Client
    {
        $client = Client::create(array_merge([
            'company_name' => 'Campus Elite',
            'billing_terms' => 'net_30',
            'billing_email' => 'billing@campuselite.test',
            'is_active' => true,
        ], $attrs));
        ClientContact::create(['client_id' => $client->id, 'name' => 'Sandre Brown', 'email' => 'sandre@campuselite.test', 'is_primary' => true]);

        return $client;
    }

    private function invoice(Client $client, array $attrs = []): Invoice
    {
        return Invoice::create(array_merge([
            'invoice_number' => 'INV-'.str_pad((string) (Invoice::count() + 1), 4, '0', STR_PAD_LEFT),
            'title' => 'Quarterly maintenance',
            'client_id' => $client->id,
            'created_by' => $this->admin->id,
            'status' => 'overdue',
            'issue_date' => now()->subDays(45)->toDateString(),
            'due_date' => now()->subDays(15)->toDateString(),
            'subtotal' => 1200,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 1200,
            'amount_paid' => 0,
        ], $attrs));
    }

    private function bill(array $attrs = []): SubscriptionBill
    {
        return SubscriptionBill::create(array_merge([
            'service_name' => 'DigitalOcean',
            'category' => 'hosting',
            'amount' => 48,
            'billing_cycle' => 'monthly',
            'next_due_date' => now()->addDays(2)->toDateString(),
            'status' => 'upcoming',
            'is_active' => true,
            'auto_renew' => true,
        ], $attrs));
    }

    private function claudeAnswers(string $subject, string $body): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'id' => 'msg_1',
            'model' => 'claude-test',
            'content' => [['type' => 'text', 'text' => json_encode(['subject' => $subject, 'body' => $body])]],
            'usage' => ['input_tokens' => 120, 'output_tokens' => 90],
        ])]);
    }

    /* ---- the treasury ---- */

    public function test_the_treasury_follows_real_money(): void
    {
        GameState::current()->update(['opening_balance' => 1000, 'opening_balance_at' => '2026-12-01']);
        $client = $this->client();
        $invoice = $this->invoice($client, ['status' => 'sent']);
        $ledger = app(GameLedger::class);

        $payment = Payment::create(['invoice_id' => $invoice->id, 'amount' => 250, 'payment_date' => '2026-12-10', 'payment_method' => 'bank_transfer', 'recorded_by' => $this->admin->id]);
        $this->assertEqualsWithDelta(1250.0, $ledger->balance(), 0.001);

        $bill = $this->bill();
        $bill->markAsPaid();
        $bill->advanceBillingCycle();
        $this->assertEqualsWithDelta(1202.0, $ledger->balance(), 0.001);
        $this->assertSame(1, GameLedgerEntry::where('kind', 'expense')->count());

        // Marking the same payment twice never doubles the row, and an old row before the opening date does not count.
        $ledger->recordPayment($payment);
        Payment::create(['invoice_id' => $invoice->id, 'amount' => 999, 'payment_date' => '2026-11-20', 'payment_method' => 'cash', 'recorded_by' => $this->admin->id]);
        $this->assertEqualsWithDelta(1202.0, $ledger->balance(), 0.001);

        $payment->delete();
        $this->assertEqualsWithDelta(952.0, $ledger->balance(), 0.001);

        $this->actingAs($this->admin)->post('/game/ledger', ['kind' => 'expense', 'amount' => 52, 'entry_date' => '2026-12-28', 'memo' => 'Bank fee'])->assertRedirect('/game/ledger');
        $this->assertEqualsWithDelta(900.0, $ledger->balance(), 0.001);

        $this->actingAs($this->admin)->get('/game/ledger')->assertOk()->assertSee('Bank fee')->assertSee('$900.00');
    }

    /* ---- the board ---- */

    public function test_the_scan_puts_events_on_the_board_once_and_clears_them_when_the_world_does(): void
    {
        $client = $this->client();
        $quiet = $this->client(['company_name' => 'Old Friend Ltd']);
        $quiet->forceFill(['created_at' => now()->subDays(90)])->saveQuietly();
        $overdue = $this->invoice($client);
        $this->bill();
        MonitoredEndpoint::create(['client_id' => $client->id, 'name' => 'campuselite.app', 'url' => 'https://campuselite.app', 'check_interval_minutes' => 5, 'timeout_seconds' => 10, 'degraded_threshold_ms' => 2000, 'current_status' => 'down', 'is_active' => true, 'last_error_message' => 'Connection refused']);

        $counts = app(GameScanner::class)->scan();
        $this->assertSame(['invoice_overdue', 'bill_due', 'monitor_down', 'client_quiet'], GameEvent::open()->orderBy('id')->pluck('type')->all());
        $this->assertSame(4, $counts['created']);
        $this->assertSame('high', GameEvent::where('type', 'invoice_overdue')->value('severity'));
        $this->assertSame('critical', GameEvent::where('type', 'monitor_down')->value('severity'));

        $again = app(GameScanner::class)->scan();
        $this->assertSame(0, $again['created']);
        $this->assertSame(4, GameEvent::open()->count());

        $overdue->update(['status' => 'paid', 'amount_paid' => 1200]);
        $third = app(GameScanner::class)->scan();
        $this->assertSame(1, $third['resolved']);
        $this->assertSame('resolved', GameEvent::where('type', 'invoice_overdue')->value('status'));

        $this->actingAs($this->admin)->get('/game')->assertOk()
            ->assertSee('DigitalOcean is due')
            ->assertSee('campuselite.app is down')
            ->assertSee('Old Friend Ltd has gone quiet')
            ->assertDontSee('is 15 days overdue');
    }

    public function test_an_email_move_is_drafted_by_claude_shown_first_and_then_sent(): void
    {
        Mail::fake();
        $this->claudeAnswers('A quick reminder about INV-0001', 'Hi Sandre, this is a friendly reminder that INV-0001 is past due.');
        $client = $this->client();
        $this->invoice($client);
        app(GameScanner::class)->scan();
        $event = GameEvent::where('type', 'invoice_overdue')->firstOrFail();

        $response = $this->actingAs($this->admin)->post("/game/events/{$event->id}/respond", ['option' => 'remind_friendly']);
        $action = GameAction::firstOrFail();
        $response->assertRedirect("/game/actions/{$action->id}");
        $this->assertSame('draft', $action->status);
        $this->assertSame('sandre@campuselite.test', $action->to_email);
        $this->assertSame('A quick reminder about INV-0001', $action->subject);
        $this->assertStringContainsString('Hi Sandre', $action->body);
        $this->assertStringContainsString('Best regards', $action->body);
        $this->assertSame('claude', $action->ai_meta['source']);
        Mail::assertNothingSent();

        $this->get("/game/actions/{$action->id}")->assertOk()->assertSee('A quick reminder about INV-0001')->assertSee('Drafted by Claude');

        $this->post("/game/actions/{$action->id}/send", [
            'to_email' => 'sandre@campuselite.test',
            'subject' => 'A quick reminder about INV-0001',
            'body' => $action->body,
        ])->assertRedirect('/game');

        Mail::assertSent(GameMoveMail::class, fn (GameMoveMail $mail) => $mail->hasTo('sandre@campuselite.test') && $mail->action->is($action));
        $action->refresh();
        $event->refresh();
        $this->assertSame('sent', $action->status);
        $this->assertSame('resolved', $event->status);
        $this->assertSame('remind_friendly', $event->chosen_option);
        // 20 for the option, 15 for a high-severity event, 24 for $1,200 on the table.
        $this->assertSame(59, $action->points);
        $this->assertSame(59, GameState::current()->xp);
        $stat = GameClientStat::for($client);
        $this->assertSame(1, $stat->moves);
        $this->assertSame(60, $stat->relationship_score);
        $this->assertNotNull($stat->last_contact_at);
    }

    public function test_the_standard_wording_is_used_when_the_ai_is_unavailable(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'overloaded'], 529)]);
        $client = $this->client();
        $invoice = $this->invoice($client);
        app(GameScanner::class)->scan();
        $event = GameEvent::where('type', 'invoice_overdue')->firstOrFail();

        $this->actingAs($this->admin)->post("/game/events/{$event->id}/respond", ['option' => 'remind_firm']);
        $action = GameAction::firstOrFail();
        $this->assertSame('template', $action->ai_meta['source']);
        $this->assertStringContainsString($invoice->invoice_number, $action->body);
        $this->assertStringContainsString('$1,200.00', $action->body);
        $this->get("/game/actions/{$action->id}")->assertOk()->assertSee('The AI was unavailable');
    }

    public function test_marking_a_bill_paid_from_the_board_records_the_expense_and_moves_the_bill_on(): void
    {
        $bill = $this->bill();
        app(GameScanner::class)->scan();
        $event = GameEvent::where('type', 'bill_due')->firstOrFail();

        $this->actingAs($this->admin)->post("/game/events/{$event->id}/respond", ['option' => 'mark_paid'])->assertRedirect('/game');

        $bill->refresh();
        $this->assertSame('upcoming', $bill->status);
        $this->assertSame(now()->addDays(2)->addMonth()->toDateString(), $bill->next_due_date->toDateString());
        $this->assertSame(1, GameLedgerEntry::where('kind', 'expense')->where('amount', -48)->count());
        $this->assertSame('resolved', $event->fresh()->status);
        $this->assertSame(20, GameState::current()->xp);   // 15 for the move, 5 for a medium event; no money bonus on a cost
    }

    public function test_a_client_request_can_be_logged_and_handled_as_goodwill(): void
    {
        Mail::fake();
        $this->claudeAnswers('Your banner', 'Hi Sandre, we will take care of the banner at no charge.');
        $client = $this->client();

        $this->actingAs($this->admin)->post('/game/events', [
            'client_id' => $client->id, 'title' => 'Swap the Christmas banner', 'notes' => 'Sent on WhatsApp this morning.',
            'kind' => 'relationship', 'severity' => 'low', 'channel' => 'whatsapp',
        ])->assertRedirect();
        $event = GameEvent::where('type', 'client_request')->firstOrFail();
        $this->assertSame(10, $event->relationship_delta);
        $this->assertSame('whatsapp', $event->meta['channel']);

        $this->post("/game/events/{$event->id}/respond", ['option' => 'goodwill']);
        $action = GameAction::firstOrFail();
        $this->post("/game/actions/{$action->id}/send", ['to_email' => $action->to_email, 'subject' => $action->subject, 'body' => $action->body])->assertRedirect('/game');

        Mail::assertSent(GameMoveMail::class);
        $stat = GameClientStat::for($client);
        $this->assertSame(70, $stat->relationship_score);
        $this->assertSame(1, $stat->goodwill_moves);
        $this->assertSame('Gold', $stat->level);
    }

    public function test_auto_send_sends_the_email_at_once_and_settings_are_for_admins_only(): void
    {
        Mail::fake();
        $this->claudeAnswers('Checking in', 'Hi Sandre, just checking in.');
        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->get('/game/settings')->assertForbidden();

        $this->actingAs($this->admin)->post('/game/settings', [
            'opening_balance' => 2500, 'opening_balance_at' => '2026-12-01', 'currency' => 'usd',
            'auto_send_emails' => 1, 'decay_days' => 30, 'monthly_target' => 8000,
        ])->assertRedirect('/game/settings');
        $state = GameState::current();
        $this->assertTrue($state->auto_send_emails);
        $this->assertSame('USD', $state->currency);
        $this->assertSame(30, $state->decay_days);

        $client = $this->client();
        $client->forceFill(['created_at' => now()->subDays(60)])->saveQuietly();
        app(GameScanner::class)->scan();
        $event = GameEvent::where('type', 'client_quiet')->firstOrFail();

        $this->actingAs($staff)->post("/game/events/{$event->id}/respond", ['option' => 'check_in'])->assertRedirect('/game');
        Mail::assertSent(GameMoveMail::class);
        $this->assertSame('sent', GameAction::firstOrFail()->status);
        $this->assertSame('resolved', $event->fresh()->status);
    }

    public function test_snoozed_and_dismissed_events_leave_the_board(): void
    {
        $client = $this->client();
        $this->invoice($client);
        $this->bill();
        app(GameScanner::class)->scan();
        $invoiceEvent = GameEvent::where('type', 'invoice_overdue')->firstOrFail();
        $billEvent = GameEvent::where('type', 'bill_due')->firstOrFail();

        $this->actingAs($this->admin)->post("/game/events/{$invoiceEvent->id}/respond", ['option' => 'snooze_week'])->assertRedirect('/game');
        $this->post("/game/events/{$billEvent->id}/dismiss")->assertRedirect('/game');

        $this->assertTrue($invoiceEvent->fresh()->isSnoozed());
        $this->assertSame('open', $invoiceEvent->fresh()->status);
        $this->assertSame('dismissed', $billEvent->fresh()->status);
        $this->get('/game')->assertOk()->assertSee('Board clear.')->assertSee('1 snoozed');

        $this->travel(8)->days();
        $this->get('/game')->assertOk()->assertSee('days overdue');
    }
}
