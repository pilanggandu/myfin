<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditPayment;
use App\Models\FinancialTransaction;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Member;
use App\Models\RecurringOccurrence;
use App\Models\RecurringSchedule;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use App\Services\RecurringService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RecurringTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    private Space $spaceA;

    private Space $spaceB;

    private Account $bca;

    private Account $gopay;

    private Category $internetCat;

    private Member $memberMe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create(['name' => 'User A', 'email' => 'a@example.com']);
        $this->spaceA = Space::create([
            'name' => 'Ruang Personal A',
            'type' => 'personal',
            'owner_id' => $this->userA->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceA->members()->attach($this->userA->id, ['role' => 'owner', 'status' => 'active']);

        $this->userB = User::factory()->create(['name' => 'User B', 'email' => 'b@example.com']);
        $this->spaceB = Space::create([
            'name' => 'Ruang Personal B',
            'type' => 'personal',
            'owner_id' => $this->userB->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceB->members()->attach($this->userB->id, ['role' => 'owner', 'status' => 'active']);

        $this->bca = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Bank BCA',
            'type' => 'bank',
            'opening_balance' => 10000000,
            'opened_on' => '2026-01-01',
        ]);

        $this->gopay = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'GoPay',
            'type' => 'e-wallet',
            'opening_balance' => 2000000,
            'opened_on' => '2026-01-01',
        ]);

        $this->internetCat = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Internet & TV',
            'type' => 'expense',
        ]);

        $this->memberMe = Member::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Me',
            'color' => '#0f4c3a',
        ]);
    }

    public function test_can_create_recurring_payment(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'expense',
                'name' => 'Tagihan IndiHome',
                'member_id' => $this->memberMe->id,
                'category_id' => $this->internetCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'start_date' => '2026-01-15',
                'amount' => 450000,
            ]);

        $schedule = RecurringSchedule::where('name', 'Tagihan IndiHome')->first();
        $this->assertNotNull($schedule);
        $this->assertEquals('expense', $schedule->type);
        $this->assertEquals(450000, $schedule->amount);
        $this->assertEquals(15, $schedule->anchor_day);
        $this->assertEquals('2026-01-15', $schedule->next_due_date->toDateString());

        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-01-15',
            'status' => 'pending',
        ]);

        $response->assertRedirect(route('recurring.show', $schedule));
    }

    public function test_can_create_recurring_transfer(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'transfer',
                'name' => 'Top Up GoPay Rutin',
                'member_id' => $this->memberMe->id,
                'source_account_id' => $this->bca->id,
                'destination_account_id' => $this->gopay->id,
                'frequency' => 'weekly',
                'start_date' => '2026-01-05',
                'amount' => 200000,
            ]);

        $schedule = RecurringSchedule::where('name', 'Top Up GoPay Rutin')->first();
        $this->assertNotNull($schedule);
        $this->assertEquals('transfer', $schedule->type);
        $this->assertEquals($this->bca->id, $schedule->source_account_id);
        $this->assertEquals($this->gopay->id, $schedule->destination_account_id);
        $this->assertNull($schedule->category_id);

        $response->assertRedirect(route('recurring.show', $schedule));
    }

    public function test_cannot_create_recurring_transfer_with_same_source_and_destination(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'transfer',
                'name' => 'Transfer Gagal',
                'source_account_id' => $this->bca->id,
                'destination_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'start_date' => '2026-01-05',
                'amount' => 100000,
            ]);

        $response->assertSessionHasErrors('destination_account_id');
    }

    public function test_anchor_day_calculation_for_month_end_without_drift(): void
    {
        $schedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Sewa Kantor Akhir Bulan',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 31,
            'start_date' => '2026-01-31',
            'next_due_date' => '2026-01-31',
            'amount' => 5000000,
            'status' => 'active',
        ]);

        $nextFeb = $schedule->calculateNextDueDate(Carbon::parse('2026-01-31'));
        $this->assertEquals('2026-02-28', $nextFeb->toDateString());

        $nextMar = $schedule->calculateNextDueDate($nextFeb);
        $this->assertEquals('2026-03-31', $nextMar->toDateString());

        $nextApr = $schedule->calculateNextDueDate($nextMar);
        $this->assertEquals('2026-04-30', $nextApr->toDateString());

        $nextMay = $schedule->calculateNextDueDate($nextApr);
        $this->assertEquals('2026-05-31', $nextMay->toDateString());
    }

    public function test_leap_year_yearly_frequency_calculation(): void
    {
        $schedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Langganan Kabisat',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'yearly',
            'anchor_day' => 29,
            'start_date' => '2024-02-29',
            'next_due_date' => '2024-02-29',
            'amount' => 1000000,
            'status' => 'active',
        ]);

        $next2025 = $schedule->calculateNextDueDate(Carbon::parse('2024-02-29'));
        $this->assertEquals('2025-02-28', $next2025->toDateString());

        $next2026 = $schedule->calculateNextDueDate(Carbon::parse('2025-02-28'));
        $this->assertEquals('2026-02-28', $next2026->toDateString());

        $next2028 = $schedule->calculateNextDueDate(Carbon::parse('2027-02-28'));
        $this->assertEquals('2028-02-29', $next2028->toDateString());
    }

    public function test_due_status_respects_space_timezone(): void
    {
        $todayStr = Carbon::now('Asia/Jakarta')->toDateString();
        $yesterdayStr = Carbon::now('Asia/Jakarta')->subDay()->toDateString();
        $tomorrowStr = Carbon::now('Asia/Jakarta')->addDay()->toDateString();

        $scheduleOverdue = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Overdue Test',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 1,
            'start_date' => $yesterdayStr,
            'next_due_date' => $yesterdayStr,
            'amount' => 100000,
            'status' => 'active',
        ]);

        $scheduleToday = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Today Test',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 1,
            'start_date' => $todayStr,
            'next_due_date' => $todayStr,
            'amount' => 100000,
            'status' => 'active',
        ]);

        $scheduleUpcoming = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Upcoming Test',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 1,
            'start_date' => $tomorrowStr,
            'next_due_date' => $tomorrowStr,
            'amount' => 100000,
            'status' => 'active',
        ]);

        $this->assertEquals('overdue', $scheduleOverdue->dueStatus('Asia/Jakarta'));
        $this->assertEquals('due', $scheduleToday->dueStatus('Asia/Jakarta'));
        $this->assertEquals('upcoming', $scheduleUpcoming->dueStatus('Asia/Jakarta'));
    }

    public function test_confirm_occurrence_records_financial_transaction_and_advances_schedule(): void
    {
        $service = app(RecurringService::class);
        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Sewa Bulanan',
            'member_id' => $this->memberMe->id,
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-10',
            'amount' => 1200000,
        ]);

        $bcaInitial = $this->bca->currentBalance();

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post("/recurring/{$schedule->id}/confirm", [
                'due_date' => '2026-01-10',
                'amount' => 1200000,
                'transaction_date' => '2026-01-10',
            ]);

        $response->assertRedirect();

        $this->bca->refresh();
        $this->assertEquals($bcaInitial - 1200000, $this->bca->currentBalance());

        $occurrence = RecurringOccurrence::where('recurring_schedule_id', $schedule->id)
            ->where('due_date', '2026-01-10')
            ->first();

        $this->assertNotNull($occurrence);
        $this->assertTrue($occurrence->isConfirmed());
        $this->assertNotNull($occurrence->transaction_id);

        $tx = $occurrence->transaction;
        $this->assertEquals('expense', $tx->type);
        $this->assertEquals(1200000, $tx->totalAmount());
        $this->assertEquals($this->memberMe->id, $tx->member_id);

        $schedule->refresh();
        $this->assertEquals('2026-02-10', $schedule->next_due_date->toDateString());

        $nextOccurrence = RecurringOccurrence::where('recurring_schedule_id', $schedule->id)
            ->where('due_date', '2026-02-10')
            ->first();

        $this->assertNotNull($nextOccurrence);
        $this->assertTrue($nextOccurrence->isPending());
    }

    public function test_cannot_confirm_same_occurrence_twice(): void
    {
        $service = app(RecurringService::class);
        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Tagihan Air PDAM',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-10',
            'amount' => 150000,
        ]);

        $service->confirmOccurrence($schedule, '2026-01-10', $this->userA);

        $this->expectException(ValidationException::class);
        $service->confirmOccurrence($schedule, '2026-01-10', $this->userA);
    }

    public function test_recurring_transfer_cash_flow_neutrality(): void
    {
        $service = app(RecurringService::class);
        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'transfer',
            'name' => 'Pindahan Rutin BCA ke GoPay',
            'source_account_id' => $this->bca->id,
            'destination_account_id' => $this->gopay->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-05',
            'amount' => 500000,
        ]);

        $spaceTotalBefore = $this->spaceA->totalBalance();
        $bcaBefore = $this->bca->currentBalance();
        $gopayBefore = $this->gopay->currentBalance();

        $tx = $service->confirmOccurrence($schedule, '2026-01-05', $this->userA);

        $this->bca->refresh();
        $this->gopay->refresh();

        $this->assertEquals($bcaBefore - 500000, $this->bca->currentBalance());
        $this->assertEquals($gopayBefore + 500000, $this->gopay->currentBalance());
        $this->assertEquals($spaceTotalBefore, $this->spaceA->totalBalance());

        $this->assertEquals('transfer', $tx->type);
        $this->assertNull($tx->category_id);
    }

    public function test_skip_occurrence_advances_due_date_without_transaction(): void
    {
        $service = app(RecurringService::class);
        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Tagihan Langganan Gym',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-01',
            'amount' => 300000,
        ]);

        $txCountBefore = FinancialTransaction::where('space_id', $this->spaceA->id)->count();

        $service->skipOccurrence($schedule, '2026-01-01', $this->userA, 'Libur cuti gym');

        $schedule->refresh();
        $this->assertEquals('2026-02-01', $schedule->next_due_date->toDateString());

        $occurrence = RecurringOccurrence::where('recurring_schedule_id', $schedule->id)
            ->where('due_date', '2026-01-01')
            ->first();

        $this->assertNotNull($occurrence);
        $this->assertTrue($occurrence->isSkipped());
        $this->assertNull($occurrence->transaction_id);

        $this->assertEquals($txCountBefore, FinancialTransaction::where('space_id', $this->spaceA->id)->count());
    }

    public function test_voiding_transaction_reverts_occurrence_back_to_pending(): void
    {
        $service = app(RecurringService::class);
        $txService = app(TransactionService::class);

        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Spotify Family',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-12',
            'amount' => 86000,
        ]);

        $tx = $service->confirmOccurrence($schedule, '2026-01-12', $this->userA);

        $occurrence = RecurringOccurrence::where('recurring_schedule_id', $schedule->id)
            ->where('due_date', '2026-01-12')
            ->first();

        $this->assertTrue($occurrence->isConfirmed());
        $this->assertEquals($tx->id, $occurrence->transaction_id);

        $txService->voidTransaction($tx, $this->userA, 'Salah periode tagihan');

        $occurrence->refresh();
        $this->assertTrue($occurrence->isPending());
        $this->assertNull($occurrence->transaction_id);
    }

    public function test_space_isolation_for_recurring_schedules(): void
    {
        $service = app(RecurringService::class);
        $scheduleB = $service->createSchedule($this->spaceB, $this->userB, [
            'type' => 'expense',
            'name' => 'Secret Schedule B',
            'category_id' => Category::create(['space_id' => $this->spaceB->id, 'name' => 'Cat B', 'type' => 'expense'])->id,
            'source_account_id' => Account::create(['space_id' => $this->spaceB->id, 'name' => 'Acc B', 'type' => 'bank', 'opening_balance' => 1000000, 'opened_on' => '2026-01-01'])->id,
            'frequency' => 'monthly',
            'start_date' => '2026-01-01',
            'amount' => 100000,
        ]);

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get("/recurring/{$scheduleB->id}");

        $response->assertStatus(403);
    }

    public function test_user_can_create_recurring_schedule_with_variable_amount(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'expense',
                'name' => 'Tagihan Listrik PLN',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-05',
                'end_date' => '2026-11-10',
                'is_variable_amount' => '1',
            ]);

        $schedule = RecurringSchedule::where('name', 'Tagihan Listrik PLN')->first();
        $this->assertNotNull($schedule);
        $response->assertRedirect("/recurring/{$schedule->id}");
        $this->assertTrue($schedule->is_variable_amount);
        $this->assertNull($schedule->amount);

        $occurrence = RecurringOccurrence::where('recurring_schedule_id', $schedule->id)->first();
        $this->assertNotNull($occurrence);
        $this->assertNull($occurrence->amount);
    }

    public function test_user_can_create_recurring_schedule_with_flexible_account(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'expense',
                'name' => 'Belanja Pasar Bulanan',
                'category_id' => $this->internetCat->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-05',
                'amount' => 500000,
            ]);

        $schedule = RecurringSchedule::where('name', 'Belanja Pasar Bulanan')->first();
        $this->assertNotNull($schedule);
        $response->assertRedirect("/recurring/{$schedule->id}");
        $this->assertNull($schedule->source_account_id);
    }

    public function test_user_can_confirm_flexible_schedule_by_selecting_account(): void
    {
        $schedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Wifi Kamar Kos',
            'category_id' => $this->internetCat->id,
            'source_account_id' => null,
            'frequency' => 'monthly',
            'anchor_day' => 5,
            'start_date' => '2026-11-05',
            'next_due_date' => '2026-11-05',
            'amount' => 250000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $gopayBefore = $this->gopay->currentBalance();

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post("/recurring/{$schedule->id}/confirm", [
                'due_date' => '2026-11-05',
                'source_account_id' => $this->gopay->id,
                'amount' => 250000,
            ]);

        $response->assertSessionHas('status');
        $this->assertEquals($gopayBefore - 250000, $this->gopay->fresh()->currentBalance());
    }

    public function test_transfer_schedule_still_requires_source_account(): void
    {
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'transfer',
                'name' => 'Tabungan Otomatis',
                'destination_account_id' => $this->gopay->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-05',
                'amount' => 100000,
            ]);

        $response->assertSessionHasErrors('source_account_id');
    }

    public function test_paused_and_cancelled_schedules_are_excluded_from_active_scope_and_dashboard_summary(): void
    {
        $service = app(RecurringService::class);
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $active = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Aktif Tagihan',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 5,
            'start_date' => $today,
            'next_due_date' => $today,
            'amount' => 100000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $paused = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Dijeda Tagihan',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 5,
            'start_date' => $today,
            'next_due_date' => $today,
            'amount' => 200000,
            'status' => 'paused',
            'created_by' => $this->userA->id,
        ]);

        $cancelled = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Batal Tagihan',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 5,
            'start_date' => $today,
            'next_due_date' => $today,
            'amount' => 300000,
            'status' => 'cancelled',
            'created_by' => $this->userA->id,
        ]);

        $activeIds = RecurringSchedule::where('space_id', $this->spaceA->id)->active()->pluck('id');
        $this->assertTrue($activeIds->contains($active->id));
        $this->assertFalse($activeIds->contains($paused->id));
        $this->assertFalse($activeIds->contains($cancelled->id));

        $summary = $service->getDashboardSummary($this->spaceA);
        $this->assertEquals(1, $summary['due_today_count']);
        $this->assertCount(1, $summary['items']);
        $this->assertEquals('Aktif Tagihan', $summary['items'][0]['name']);

        // Paused tab shows paused schedule
        $pausedResponse = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get('/recurring?status=paused');
        $pausedResponse->assertOk();
        $pausedResponse->assertSee('Dijeda Tagihan');
        $pausedResponse->assertDontSee('Aktif Tagihan');
    }

    public function test_skipping_past_pending_occurrence_does_not_rewind_next_due_date(): void
    {
        $service = app(RecurringService::class);

        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Test Skip Past',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-07',
            'amount' => 349000,
        ]);

        // Confirm Nov 7 -> next_due_date becomes 2026-12-07
        $tx = $service->confirmOccurrence($schedule, '2026-11-07', $this->userA);
        $schedule->refresh();
        $this->assertEquals('2026-12-07', $schedule->next_due_date->toDateString());

        // Void Nov 7 TX -> Nov 7 occurrence reverts to pending, next_due_date stays 2026-12-07
        app(TransactionService::class)->voidTransaction($tx, $this->userA);
        $schedule->refresh();
        $this->assertEquals('2026-12-07', $schedule->next_due_date->toDateString());

        // Skip the reverted Nov 7 occurrence -> next_due_date MUST remain 2026-12-07
        $occ = $service->skipOccurrence($schedule, '2026-11-07', $this->userA, 'Batal bulan Nov');
        $this->assertTrue($occ->isSkipped());
        $schedule->refresh();
        $this->assertEquals('2026-12-07', $schedule->next_due_date->toDateString());
    }

    public function test_updating_start_date_recalculates_next_due_date_anchor_day_and_calendar_projection(): void
    {
        $service = app(RecurringService::class);

        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Chatgpt',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-07',
            'amount' => 349000,
        ]);

        // Awalnya Nov 7 & Dec 7
        $this->assertEquals(7, $schedule->anchor_day);
        $this->assertEquals('2026-11-07', $schedule->next_due_date->toDateString());

        // User mengubah Tanggal Mulai ke 2026-11-19 via endpoint edit (sekaligus mengirim next_due_date lama seperti behavior form)
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put("/recurring/{$schedule->id}", [
                'name' => 'Langganan Chatgpt',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'status' => 'active',
                'amount' => 349000,
                'start_date' => '2026-11-19',
                'next_due_date' => '2026-11-07',
            ]);

        $response->assertRedirect(route('recurring.show', $schedule));

        $schedule->refresh();
        $this->assertEquals(19, $schedule->anchor_day);
        $this->assertEquals('2026-11-19', $schedule->start_date->toDateString());
        $this->assertEquals('2026-11-19', $schedule->next_due_date->toDateString());

        // Stale pending occurrence tgl 7 terhapus, diganti tgl 19
        $this->assertDatabaseMissing('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-07',
        ]);
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-19',
            'status' => 'pending',
        ]);

        // Cek laporan kalender Desember 2026: harus pindah dari tgl 7 ke tgl 19!
        $reportResponse = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get('/reports?tab=daily&view=calendar&year=2026&month=12');

        $reportResponse->assertOk();
        $reportResponse->assertViewHas('calendarWeeks', function ($weeks) {
            $day7 = null;
            $day19 = null;
            foreach ($weeks as $week) {
                foreach ($week as $day) {
                    if ($day->date === '2026-12-07') {
                        $day7 = $day;
                    }
                    if ($day->date === '2026-12-19') {
                        $day19 = $day;
                    }
                }
            }

            $this->assertNotNull($day7);
            $this->assertEquals(0, $day7->bills_count);

            $this->assertNotNull($day19);
            $this->assertEquals(1, $day19->bills_count);
            $this->assertEquals('Langganan Chatgpt', $day19->bills[0]['title']);

            return true;
        });
    }

    public function test_updating_start_date_after_prior_occurrence_confirmed_advances_next_due_date_day(): void
    {
        $service = app(RecurringService::class);

        $schedule = $service->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Chatgpt Cycle',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-07',
            'amount' => 349000,
        ]);

        // Konfirmasi Nov 7 -> next_due_date geser ke 2026-12-07
        $service->confirmOccurrence($schedule, '2026-11-07', $this->userA);
        $schedule->refresh();
        $this->assertEquals('2026-12-07', $schedule->next_due_date->toDateString());

        // Edit start_date menjadi 2026-11-19 -> next_due_date otomatis berubah menjadi 2026-12-19
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put("/recurring/{$schedule->id}", [
                'name' => 'Langganan Chatgpt Cycle',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'status' => 'active',
                'amount' => 349000,
                'start_date' => '2026-11-19',
                'next_due_date' => '2026-12-07',
            ]);

        $response->assertRedirect(route('recurring.show', $schedule));

        $schedule->refresh();
        $this->assertEquals(19, $schedule->anchor_day);
        $this->assertEquals('2026-12-19', $schedule->next_due_date->toDateString());
        $this->assertDatabaseMissing('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-12-07',
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-12-19',
            'status' => 'pending',
        ]);
    }

    public function test_updating_schedule_with_archived_category_succeeds_and_invalid_end_date_shows_error(): void
    {
        $archivedCat = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Kategori Arsip',
            'type' => 'expense',
            'archived_at' => now(),
        ]);

        $schedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Langganan Arsip Cat',
            'category_id' => $archivedCat->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 7,
            'start_date' => '2026-11-07',
            'next_due_date' => '2026-11-07',
            'amount' => 100000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        // Validasi invalid end_date < start_date harus menampilkan pesan error di form edit
        $invalidResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->from("/recurring/{$schedule->id}/edit")
            ->followingRedirects()
            ->put("/recurring/{$schedule->id}", [
                'name' => 'Langganan Arsip Cat',
                'category_id' => $archivedCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'status' => 'active',
                'amount' => 100000,
                'start_date' => '2026-11-19',
                'end_date' => '2026-11-10',
            ]);

        $invalidResp->assertOk();
        $invalidResp->assertSee('Perubahan gagal disimpan', false);
        $invalidResp->assertSee('Tanggal berakhir tidak boleh sebelum tanggal mulai.', false);

        // Update dengan kategori lama yang terarsip dan tanggal valid harus berhasil
        $validResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put("/recurring/{$schedule->id}", [
                'name' => 'Langganan Arsip Cat',
                'category_id' => $archivedCat->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'status' => 'active',
                'amount' => 100000,
                'start_date' => '2026-11-19',
            ]);

        $validResp->assertRedirect(route('recurring.show', $schedule));
        $schedule->refresh();
        $this->assertEquals(19, $schedule->anchor_day);
        $this->assertEquals('2026-11-19', $schedule->next_due_date->toDateString());
    }

    public function test_credit_card_and_loan_accounts_are_rejected_for_new_recurring_schedules(): void
    {
        $ccAccount = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'BCA Blibli Card',
            'type' => 'credit_card',
            'opening_balance' => 0,
            'opened_on' => '2026-01-01',
        ]);

        $loanAccount = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Pinjaman Bank X',
            'type' => 'loan',
            'opening_balance' => -1000000,
            'opened_on' => '2026-01-01',
        ]);

        // Halaman create tidak boleh menampilkan credit_card / loan di dropdown akun recurring
        $createResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get('/recurring/create');
        $createResp->assertOk();
        $formAccountIds = $createResp->viewData('accounts')->pluck('id');
        $this->assertTrue($formAccountIds->contains($this->bca->id));
        $this->assertFalse($formAccountIds->contains($ccAccount->id));
        $this->assertFalse($formAccountIds->contains($loanAccount->id));

        // POST expense pakai credit card harus ditolak
        $expenseResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'expense',
                'name' => 'Langganan CC',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $ccAccount->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'amount' => 100000,
            ]);
        $expenseResp->assertSessionHasErrors('source_account_id');

        // POST transfer ke loan harus ditolak
        $transferResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post('/recurring', [
                'type' => 'transfer',
                'name' => 'Transfer ke Loan',
                'source_account_id' => $this->bca->id,
                'destination_account_id' => $loanAccount->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'amount' => 100000,
            ]);
        $transferResp->assertSessionHasErrors('destination_account_id');
    }

    public function test_legacy_recurring_schedule_with_credit_card_shows_warning_and_can_be_paused_or_archived(): void
    {
        $ccAccount = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'BCA Legacy Card',
            'type' => 'credit_card',
            'opening_balance' => 0,
            'opened_on' => '2026-01-01',
        ]);

        $otherCcAccount = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Mandiri Other Card',
            'type' => 'credit_card',
            'opening_balance' => 0,
            'opened_on' => '2026-01-01',
        ]);

        $legacySchedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Legacy CC Subscription',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $ccAccount->id,
            'frequency' => 'monthly',
            'anchor_day' => 10,
            'start_date' => '2026-11-10',
            'next_due_date' => '2026-11-10',
            'amount' => 349000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $showResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get("/recurring/{$legacySchedule->id}");
        $showResp->assertOk();
        $showResp->assertSee('Rekening Sumber Terhubung ke Akun Kredit');

        // Mengarsipkan / menjeda jadwal legacy dengan tetap memakai ID kartu kredit lamanya harus berhasil
        $pauseResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put("/recurring/{$legacySchedule->id}", [
                'name' => 'Legacy CC Subscription',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $ccAccount->id,
                'frequency' => 'monthly',
                'status' => 'paused',
                'amount' => 349000,
                'start_date' => '2026-11-10',
            ]);
        $pauseResp->assertRedirect(route('recurring.show', $legacySchedule));
        $this->assertEquals('paused', $legacySchedule->fresh()->status);

        // Mengganti ke kartu kredit lain harus ditolak
        $switchCcResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put("/recurring/{$legacySchedule->id}", [
                'name' => 'Legacy CC Subscription',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $otherCcAccount->id,
                'frequency' => 'monthly',
                'status' => 'active',
                'amount' => 349000,
                'start_date' => '2026-11-10',
            ]);
        $switchCcResp->assertSessionHasErrors('source_account_id');
    }

    public function test_user_can_create_and_confirm_recurring_expense_using_credit_card_and_record_installment_statement_item(): void
    {
        $creditCard = app(CreditService::class)->createCreditAccount($this->spaceA, [
            'name' => 'BCA Visa',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
            'billing_cycle_day' => 20,
            'due_day' => 5,
        ]);

        $createResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.create'));

        $createResp->assertOk();
        $this->assertTrue($createResp->viewData('accounts')->pluck('id')->contains($creditCard->account_id));

        $storeResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.store'), [
                'type' => 'expense',
                'name' => 'Netflix Premium',
                'category_id' => $this->internetCat->id,
                'source_account_id' => $creditCard->account_id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'amount' => 186000,
            ]);

        $schedule = RecurringSchedule::where('name', 'Netflix Premium')->first();
        $this->assertNotNull($schedule);
        $this->assertSame('expense', $schedule->type);
        $this->assertSame($creditCard->id, $schedule->credit_account_id);
        $this->assertSame($creditCard->account_id, $schedule->source_account_id);
        $storeResp->assertRedirect(route('recurring.show', $schedule));

        $showResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.show', $schedule));

        $showResp->assertOk();
        $showResp->assertDontSee('Rekening Sumber Terhubung ke Akun Kredit');
        $showResp->assertSee('BCA Visa', false);

        $confirmResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-10',
                'transaction_date' => '2026-11-10',
                'source_account_id' => $creditCard->account_id,
                'amount' => 186000,
            ]);

        $confirmResp->assertRedirect();

        $plan = InstallmentPlan::where('credit_account_id', $creditCard->id)->first();
        $this->assertNotNull($plan);
        $this->assertSame(1, $plan->tenor);
        $this->assertEquals(186000, $plan->total_amount);

        $installment = Installment::where('installment_plan_id', $plan->id)->first();
        $this->assertNotNull($installment);
        $this->assertSame('pending', $installment->status);
        $this->assertSame('2026-12-05', $installment->due_date->toDateString());

        $creditCard->refresh();
        $this->assertEquals(186000, $creditCard->currentLiability());
        $this->assertEquals(4814000, $creditCard->availableLimit());
        $this->assertEquals(10000000, $this->bca->fresh()->currentBalance());

        $schedule->refresh();
        $this->assertSame('2026-12-10', $schedule->next_due_date->toDateString());
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-10',
            'status' => 'confirmed',
            'transaction_id' => $plan->financial_transaction_id,
        ]);
    }

    public function test_recurring_expense_on_credit_card_rejects_confirmation_when_credit_limit_exceeded(): void
    {
        $creditCard = app(CreditService::class)->createCreditAccount($this->spaceA, [
            'name' => 'Kartu Limit Kecil',
            'type' => 'paylater',
            'credit_limit' => 100000,
            'billing_cycle_day' => 20,
            'due_day' => 5,
        ]);

        $schedule = app(RecurringService::class)->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Langganan Cloud',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $creditCard->account_id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-10',
            'amount' => 250000,
        ]);

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-10',
                'transaction_date' => '2026-11-10',
                'source_account_id' => $creditCard->account_id,
                'amount' => 250000,
            ]);

        $response->assertSessionHasErrors('amount');
        $this->assertSame(0, InstallmentPlan::count());
        $this->assertEquals(100000, $creditCard->fresh()->availableLimit());
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-10',
            'status' => 'pending',
        ]);
    }

    public function test_user_can_create_edit_and_confirm_recurring_credit_payment_schedule(): void
    {
        $creditService = app(CreditService::class);
        $creditCard = $creditService->createCreditAccount($this->spaceA, [
            'name' => 'Mandiri Card',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
            'billing_cycle_day' => 25,
            'due_day' => 10,
        ]);

        $plan = $creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $creditCard->id,
            'category_id' => $this->internetCat->id,
            'name' => 'Belanja Router',
            'total_amount' => 1500000,
            'tenor' => 1,
            'start_date' => '2026-11-01',
            'first_due_date' => '2026-11-10',
        ]);

        $createResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.create', ['type' => 'credit_payment', 'credit_account_id' => $creditCard->id]));

        $createResp->assertOk();

        $storeResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.store'), [
                'type' => 'credit_payment',
                'name' => 'Bayar Tagihan Mandiri Card',
                'credit_account_id' => $creditCard->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'is_variable_amount' => '1',
            ]);

        $schedule = RecurringSchedule::where('name', 'Bayar Tagihan Mandiri Card')->first();
        $this->assertNotNull($schedule);
        $this->assertSame('credit_payment', $schedule->type);
        $this->assertSame($creditCard->id, $schedule->credit_account_id);
        $this->assertSame($this->bca->id, $schedule->source_account_id);
        $this->assertTrue($schedule->is_variable_amount);
        $this->assertNull($schedule->amount);
        $storeResp->assertRedirect(route('recurring.show', $schedule));

        $updateResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->put(route('recurring.update', $schedule), [
                'name' => 'Tagihan Bulanan Mandiri Card',
                'credit_account_id' => $creditCard->id,
                'source_account_id' => $this->gopay->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'is_variable_amount' => '1',
                'status' => 'active',
            ]);

        $updateResp->assertRedirect(route('recurring.show', $schedule));
        $schedule->refresh();
        $this->assertSame('Tagihan Bulanan Mandiri Card', $schedule->name);
        $this->assertSame($this->gopay->id, $schedule->source_account_id);

        $indexResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.index', ['type' => 'credit_payment']));

        $indexResp->assertOk();
        $indexResp->assertSee('Tagihan Bulanan Mandiri Card', false);

        $showResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.show', $schedule));

        $showResp->assertOk();
        $showResp->assertSee('1.500.000', false);

        $confirmResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-10',
                'transaction_date' => '2026-11-10',
                'source_account_id' => $this->bca->id,
                'amount' => 1500000,
            ]);

        $confirmResp->assertRedirect();

        $this->assertEquals(8500000, $this->bca->fresh()->currentBalance());
        $creditCard->refresh();
        $this->assertEquals(0, $creditCard->currentLiability());
        $this->assertEquals(10000000, $creditCard->availableLimit());
        $this->assertSame('completed', $plan->fresh()->status);

        $payment = CreditPayment::where('credit_account_id', $creditCard->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(1500000, $payment->total_amount);
        $this->assertSame('credit_payment', $payment->transaction->type);

        $schedule->refresh();
        $this->assertSame('2026-12-10', $schedule->next_due_date->toDateString());
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-10',
            'status' => 'confirmed',
            'transaction_id' => $payment->transaction_id,
        ]);
    }

    public function test_recurring_credit_payment_rejects_invalid_source_or_cross_space_credit_account_and_zero_liability(): void
    {
        $creditService = app(CreditService::class);
        $creditCardA = $creditService->createCreditAccount($this->spaceA, [
            'name' => 'Card A',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
        ]);
        $creditCardB = $creditService->createCreditAccount($this->spaceB, [
            'name' => 'Card B',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
        ]);
        $investment = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Bibit Reksadana',
            'type' => 'investment',
            'opening_balance' => 3000000,
            'opened_on' => '2026-01-01',
        ]);

        $invalidSourceResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.store'), [
                'type' => 'credit_payment',
                'name' => 'Bayar Card A',
                'credit_account_id' => $creditCardA->id,
                'source_account_id' => $investment->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'is_variable_amount' => '1',
            ]);
        $invalidSourceResp->assertSessionHasErrors('source_account_id');

        $crossSpaceResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.store'), [
                'type' => 'credit_payment',
                'name' => 'Bayar Card B',
                'credit_account_id' => $creditCardB->id,
                'source_account_id' => $this->bca->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-10',
                'is_variable_amount' => '1',
            ]);
        $crossSpaceResp->assertSessionHasErrors('credit_account_id');

        $schedule = app(RecurringService::class)->createSchedule($this->spaceA, $this->userA, [
            'type' => 'credit_payment',
            'name' => 'Bayar Card A Kosong',
            'credit_account_id' => $creditCardA->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-10',
            'is_variable_amount' => true,
        ]);

        $zeroLiabilityResp = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-10',
                'transaction_date' => '2026-11-10',
                'source_account_id' => $this->bca->id,
                'amount' => 500000,
            ]);
        $zeroLiabilityResp->assertSessionHasErrors('amount');
        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-10',
            'status' => 'pending',
        ]);
    }

    public function test_report_calendar_renders_recurring_credit_expense_and_credit_payment_schedules(): void
    {
        $creditCard = app(CreditService::class)->createCreditAccount($this->spaceA, [
            'name' => 'BCA Platinum',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
        ]);

        $recurringService = app(RecurringService::class);
        $recurringService->createSchedule($this->spaceA, $this->userA, [
            'type' => 'expense',
            'name' => 'Spotify Family',
            'category_id' => $this->internetCat->id,
            'source_account_id' => $creditCard->account_id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-12',
            'amount' => 86000,
        ]);
        $recurringService->createSchedule($this->spaceA, $this->userA, [
            'type' => 'credit_payment',
            'name' => 'Pelunasan BCA Platinum',
            'credit_account_id' => $creditCard->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-15',
            'amount' => 500000,
        ]);

        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('reports.index', ['tab' => 'daily', 'view' => 'calendar', 'year' => 2026, 'month' => 11]));

        $response->assertOk();
        $response->assertSee('Spotify Family', false);
        $response->assertSee('Pelunasan BCA Platinum', false);
        $response->assertSee('BCA Platinum', false);

        $response->assertViewHas('calendarWeeks', function ($weeks) {
            $subtitles = [];
            foreach ($weeks as $week) {
                foreach ($week as $day) {
                    foreach ($day->bills as $bill) {
                        $subtitles[$bill['title']] = $bill['subtitle'];
                    }
                }
            }

            return ($subtitles['Spotify Family'] ?? '') === 'Internet & TV • BCA Platinum'
                && ($subtitles['Pelunasan BCA Platinum'] ?? '') === 'Bank BCA → BCA Platinum';
        });
    }

    public function test_credit_payment_schedule_prevents_overpayment_and_shows_installments(): void
    {
        $creditSpendAccount = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'BCA Blibli Card',
            'type' => 'credit_card',
            'opening_balance' => 0,
            'currency' => 'IDR',
            'is_active' => true,
            'opened_on' => '2026-01-01',
        ]);

        $creditAccount = CreditAccount::create([
            'space_id' => $this->spaceA->id,
            'account_id' => $creditSpendAccount->id,
            'name' => 'BCA Blibli Card',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
        ]);

        $plan = InstallmentPlan::create([
            'space_id' => $this->spaceA->id,
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->internetCat->id,
            'name' => 'Chatgpt Plus',
            'total_amount' => 349000,
            'tenor' => 1,
            'start_date' => '2026-11-01',
            'status' => 'active',
        ]);
        $inst = Installment::create([
            'space_id' => $this->spaceA->id,
            'installment_plan_id' => $plan->id,
            'installment_number' => 1,
            'due_date' => '2026-11-19',
            'principal_amount' => 349000,
            'total_amount' => 349000,
            'status' => 'pending',
        ]);

        $schedule = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'credit_account_id' => $creditAccount->id,
            'source_account_id' => $this->bca->id,
            'type' => 'credit_payment',
            'name' => 'Bayar Tagihan BCA Blibli',
            'frequency' => 'monthly',
            'anchor_day' => 19,
            'start_date' => '2026-01-01',
            'next_due_date' => '2026-11-19',
            'amount' => 349000,
            'status' => 'active',
        ]);

        // 1. Visit recurring.show: verify installments section is displayed
        $response = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('recurring.show', $schedule));

        $response->assertOk();
        $response->assertSee('Rincian Cicilan: BCA Blibli Card', false);
        $response->assertSee('Chatgpt Plus', false);

        // 2. Try to pay more than current liability: should fail validation
        $responseFail = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-19',
                'amount' => 500000,
                'source_account_id' => $this->bca->id,
            ]);

        $responseFail->assertSessionHasErrors('amount');

        // 3. Mark the installment as paid directly
        $inst->update(['status' => 'paid']);

        // Now liability is 0. Attempting to confirm payment should be prevented
        $responseFailZero = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-19',
                'amount' => 349000,
                'source_account_id' => $this->bca->id,
            ]);

        $responseFailZero->assertSessionHasErrors('amount');
    }
}
