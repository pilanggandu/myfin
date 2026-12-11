<?php

namespace Tests\Feature;

use App\Mail\ReminderMail;
use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\Installment;
use App\Models\RecurringSchedule;
use App\Models\Reminder;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use App\Services\RecurringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DirectReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    private Space $spaceA;

    private Space $spaceB;

    private Account $bankA;

    private Category $expenseCatA;

    private CreditAccount $creditCardA;

    private CreditService $creditService;

    private RecurringService $recurringService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create([
            'name' => 'Rafi Pratama',
            'email' => 'rafi@example.com',
            'phone' => '081234567890',
            'email_notifications_enabled' => true,
            'whatsapp_notifications_enabled' => true,
        ]);

        $this->spaceA = Space::create([
            'name' => 'Ruang Personal Rafi',
            'type' => 'personal',
            'owner_id' => $this->userA->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceA->members()->attach($this->userA->id, ['role' => 'owner', 'status' => 'active']);

        $this->userB = User::factory()->create([
            'name' => 'Sinta Wijaya',
            'email' => 'sinta@example.com',
            'phone' => '085611112222',
        ]);

        $this->spaceB = Space::create([
            'name' => 'Ruang Personal Sinta',
            'type' => 'personal',
            'owner_id' => $this->userB->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceB->members()->attach($this->userB->id, ['role' => 'owner', 'status' => 'active']);

        $this->bankA = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Bank BCA',
            'type' => 'bank',
            'opening_balance' => 15000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->expenseCatA = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Elektronik & Utilitas',
            'type' => 'expense',
        ]);

        $this->creditService = app(CreditService::class);
        $this->recurringService = app(RecurringService::class);

        $this->creditCardA = $this->creditService->createCreditAccount($this->spaceA, [
            'name' => 'Mandiri Visa',
            'type' => 'credit_card',
            'credit_limit' => 20000000,
            'billing_cycle_day' => 15,
            'due_day' => 5,
        ]);
    }

    public function test_guest_is_redirected_when_posting_direct_reminder(): void
    {
        $response = $this->post(route('reminders.direct'), [
            'source_type' => 'credit_statement',
            'source_id' => $this->creditCardA->id,
            'action' => 'send_now',
            'title' => 'Tagihan Uji Coba',
            'channel' => 'email',
            'frequency' => 'monthly',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_other_user_cannot_mutate_or_trigger_reminder_of_another_user_or_space(): void
    {
        $reminderA = Reminder::create([
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'title' => 'Tagihan Privat Rafi',
            'type' => 'bill_payment',
            'channel' => 'email',
            'frequency' => 'monthly',
            'is_active' => true,
        ]);

        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->put(route('reminders.update', $reminderA), [
                'title' => 'Disusupi',
                'type' => 'bill_payment',
                'channel' => 'email',
                'frequency' => 'once',
            ])
            ->assertStatus(403);

        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->post(route('reminders.toggleActive', $reminderA))
            ->assertStatus(403);

        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->post(route('reminders.sendNow', $reminderA))
            ->assertStatus(403);

        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->delete(route('reminders.destroy', $reminderA))
            ->assertStatus(403);

        // User B tries triggering direct reminder on Space A CreditAccount (returns 404 to avoid leaking existence)
        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'credit_statement',
                'source_id' => $this->creditCardA->id,
                'action' => 'send_now',
                'title' => 'Intip Tagihan',
                'channel' => 'email',
                'frequency' => 'monthly',
            ])
            ->assertStatus(404);
    }

    public function test_credit_statement_shows_button_and_dispatches_instant_direct_reminder_without_creating_schedule(): void
    {
        Mail::fake();

        $this->creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $this->creditCardA->id,
            'category_id' => $this->expenseCatA->id,
            'name' => 'Kamera Mirrorless',
            'total_amount' => 6000000,
            'tenor' => 6,
            'start_date' => now()->toDateString(),
            'first_due_date' => now()->toDateString(),
        ]);

        $monthKey = now()->format('Y-m');

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('credit.index', ['tab' => 'accounts']))
            ->assertOk()
            ->assertSee('data-dr-source-type="credit_statement"', false)
            ->assertSee('Ingatkan');

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('credit.accounts.statement', ['creditAccount' => $this->creditCardA, 'month' => $monthKey]))
            ->assertOk()
            ->assertSee('data-dr-source-type="credit_statement"', false);

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'credit_statement',
                'source_id' => $this->creditCardA->id,
                'statement_month' => $monthKey,
                'action' => 'send_now',
                'save_schedule' => 0,
                'title' => 'Bayar Tagihan Mandiri Visa',
                'channel' => 'both',
                'target_phone' => '081399998888',
                'amount' => 1000000,
                'due_date' => now()->toDateString(),
                'frequency' => 'monthly',
                'notes' => 'Transfer dari BCA sebelum sore.',
            ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('scheduled', false)
            ->assertJsonPath('wa_recipient', '6281399998888');

        $waLink = $response->json('wa_direct_link');
        $this->assertNotNull($waLink);
        $this->assertStringContainsString('phone=6281399998888', $waLink);

        $expectedActionUrl = route('credit.accounts.statement', [
            'creditAccount' => $this->creditCardA,
            'month' => $monthKey,
        ]);

        Mail::assertSent(ReminderMail::class, function (ReminderMail $mail) use ($expectedActionUrl): bool {
            return $mail->hasTo($this->userA->email)
                && $mail->subjectTitle === 'Bayar Tagihan Mandiri Visa'
                && $mail->actionUrl === $expectedActionUrl;
        });

        // No scheduled reminder persisted when save_schedule is false
        $this->assertSame(0, Reminder::where('space_id', $this->spaceA->id)->count());

        $this->assertDatabaseHas('reminder_logs', [
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'channel' => 'email',
            'status' => 'sent',
            'title' => 'Bayar Tagihan Mandiri Visa',
        ]);

        $this->assertDatabaseHas('reminder_logs', [
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'channel' => 'whatsapp',
            'recipient' => '6281399998888',
            'status' => 'direct_ready',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'space_id' => $this->spaceA->id,
            'module' => 'reminder',
            'action' => 'sent',
        ]);
    }

    public function test_installment_direct_reminder_links_and_updates_without_duplicates_and_supports_contact_picker(): void
    {
        Mail::fake();

        // Simulate user without phone configured
        $this->userA->update(['phone' => null]);

        $plan = $this->creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $this->creditCardA->id,
            'category_id' => $this->expenseCatA->id,
            'name' => 'Laptop Kerja',
            'total_amount' => 3000000,
            'tenor' => 3,
            'start_date' => now()->toDateString(),
            'first_due_date' => now()->toDateString(),
        ]);

        $firstInstallment = $plan->installments()->orderBy('installment_number')->firstOrFail();

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('credit.index', ['tab' => 'plans']))
            ->assertOk()
            ->assertSee('data-dr-source-type="installment"', false);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('credit.plans.show', $plan))
            ->assertOk()
            ->assertSee('data-dr-source-type="installment"', false)
            ->assertSee('data-dr-source-id="'.$firstInstallment->id.'"', false);

        // First call: send now via WA without phone + save schedule
        $firstResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'installment',
                'source_id' => $firstInstallment->id,
                'action' => 'send_now',
                'save_schedule' => 1,
                'title' => 'Cicilan Laptop #1',
                'channel' => 'whatsapp',
                'target_phone' => '',
                'amount' => 1000000,
                'due_date' => $firstInstallment->due_date->toDateString(),
                'reminder_time' => '08:30',
                'frequency' => 'once',
                'notes' => 'Termin pertama',
            ]);

        $firstResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('scheduled', true)
            ->assertJsonPath('wa_recipient', 'Pilih kontak WhatsApp');

        $this->assertStringStartsWith('https://api.whatsapp.com/send?text=', (string) $firstResp->json('wa_direct_link'));
        $this->assertSame(1, Reminder::where('space_id', $this->spaceA->id)->count());

        $linked = Reminder::where('space_id', $this->spaceA->id)->firstOrFail();
        $this->assertSame(Installment::class, $linked->remindable_type);
        $this->assertSame($firstInstallment->id, $linked->remindable_id);
        $this->assertNotNull($linked->last_sent_at);

        // Second call: update schedule in-place (anti-duplicate)
        $secondResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'installment',
                'source_id' => $firstInstallment->id,
                'action' => 'schedule_only',
                'title' => 'Cicilan Laptop #1 (Revisi)',
                'channel' => 'both',
                'target_phone' => '081122334455',
                'amount' => 1050000,
                'due_date' => $firstInstallment->due_date->toDateString(),
                'reminder_time' => '10:00',
                'frequency' => 'monthly',
                'notes' => 'Jadwal diperbarui',
            ]);

        $secondResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('reminder.id', $linked->id);

        $this->assertSame(1, Reminder::where('space_id', $this->spaceA->id)->count());
        $linked->refresh();
        $this->assertSame('Cicilan Laptop #1 (Revisi)', $linked->title);
        $this->assertSame('081122334455', $linked->target_phone);

        // UI now reflects Terjadwal badge
        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('credit.plans.show', $plan))
            ->assertOk()
            ->assertSee('data-dr-scheduled="1"', false)
            ->assertSee('Terjadwal');
    }

    public function test_recurring_schedule_direct_reminder_works_with_form_post_and_links_back_on_reminders_index(): void
    {
        $schedule = $this->recurringService->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Domain Tahunan ARUS',
            'category_id' => $this->expenseCatA->id,
            'source_account_id' => $this->bankA->id,
            'frequency' => 'yearly',
            'start_date' => '2026-12-20',
            'amount' => 320000,
        ]);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.index'))
            ->assertOk()
            ->assertSee('data-dr-source-type="recurring_schedule"', false)
            ->assertSee('data-dr-source-id="'.$schedule->id.'"', false);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.show', $schedule))
            ->assertOk()
            ->assertSee('data-dr-source-type="recurring_schedule"', false);

        // Non-AJAX form POST fallback should redirect back cleanly
        $postResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->from(route('recurring.show', $schedule))
            ->post(route('reminders.direct'), [
                'source_type' => 'recurring_schedule',
                'source_id' => $schedule->id,
                'action' => 'schedule_only',
                'title' => 'Perpanjang Domain ARUS',
                'channel' => 'both',
                'amount' => 320000,
                'due_date' => '2026-12-20',
                'reminder_time' => '09:00',
                'frequency' => 'once',
                'notes' => 'Perpanjang di registrar',
            ]);

        $postResp->assertRedirect(route('recurring.show', $schedule));
        $postResp->assertSessionHas('success');

        $this->assertDatabaseHas('reminders', [
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'remindable_type' => RecurringSchedule::class,
            'remindable_id' => $schedule->id,
            'title' => 'Perpanjang Domain ARUS',
            'frequency' => 'once',
        ]);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('reminders.index'))
            ->assertOk()
            ->assertSee('Buka Pembayaran Jadwal')
            ->assertSee(route('recurring.show', $schedule), false);
    }

    public function test_direct_reminder_rejects_ineligible_sources_and_invalid_payload(): void
    {
        // Validation check on empty/invalid input
        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'unknown_source',
                'source_id' => 1,
                'action' => 'send_now',
                'title' => '',
                'channel' => 'sms',
                'frequency' => 'once',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['source_type', 'title', 'channel']);

        // Statement with zero pending items rejects with 422
        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'credit_statement',
                'source_id' => $this->creditCardA->id,
                'action' => 'send_now',
                'title' => 'Tagihan Kosong',
                'channel' => 'email',
                'frequency' => 'monthly',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['source_id']);

        // Paid installment rejects with 422
        $plan = $this->creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $this->creditCardA->id,
            'category_id' => $this->expenseCatA->id,
            'name' => 'Kursi Kerja',
            'total_amount' => 1000000,
            'tenor' => 1,
            'start_date' => now()->toDateString(),
            'first_due_date' => now()->toDateString(),
        ]);
        $inst = $plan->installments()->firstOrFail();
        $inst->update(['status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'installment',
                'source_id' => $inst->id,
                'action' => 'send_now',
                'title' => 'Sudah Lunas',
                'channel' => 'email',
                'frequency' => 'once',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['source_id']);

        // Paused recurring schedule rejects with 422
        $pausedSchedule = $this->recurringService->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Dijeda',
            'category_id' => $this->expenseCatA->id,
            'source_account_id' => $this->bankA->id,
            'frequency' => 'monthly',
            'start_date' => '2026-12-20',
            'amount' => 99000,
        ]);
        $pausedSchedule->update(['status' => 'paused']);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->postJson(route('reminders.direct'), [
                'source_type' => 'recurring_schedule',
                'source_id' => $pausedSchedule->id,
                'action' => 'send_now',
                'title' => 'Jadwal Dijeda',
                'channel' => 'email',
                'frequency' => 'monthly',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['source_id']);
    }
}
