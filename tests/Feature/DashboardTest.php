<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\PlannedIncome;
use App\Models\RecurringSchedule;
use App\Models\ShortPlan;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use App\Services\RecurringService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Space $space;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->space = $this->user->ensurePersonalSpace();

        $this->account = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Rekening Operasional',
            'type' => 'bank',
            'opening_balance' => 10000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->category = $this->space->categories()->where('name', 'Belanja Harian')->firstOrFail();
    }

    public function test_recent_transactions_only_includes_posted_transactions_on_or_before_today(): void
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $yesterday = Carbon::now('Asia/Jakarta')->subDay()->toDateString();
        $tomorrow = Carbon::now('Asia/Jakarta')->addDays(3)->toDateString();

        // 1. Transaksi kemarin (posted) - harus masuk
        $txPast = FinancialTransaction::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'transaction_date' => $yesterday,
            'transaction_time' => '10:00:00',
            'description' => 'Makan Kemarin',
            'category_id' => $this->category->id,
            'status' => 'posted',
            'created_by' => $this->user->id,
            'version' => 1,
        ]);
        $txPast->entries()->create(['account_id' => $this->account->id, 'amount_signed' => -50000]);

        // 2. Transaksi hari ini (posted) - harus masuk
        $txToday = FinancialTransaction::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'transaction_date' => $today,
            'transaction_time' => '12:00:00',
            'description' => 'Makan Hari Ini',
            'category_id' => $this->category->id,
            'status' => 'posted',
            'created_by' => $this->user->id,
            'version' => 1,
        ]);
        $txToday->entries()->create(['account_id' => $this->account->id, 'amount_signed' => -75000]);

        // 3. Transaksi masa depan (posted dengan tanggal mendatang) - TIDAK BOLEH masuk ke Transaksi Terkini
        $txFuture = FinancialTransaction::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'transaction_date' => $tomorrow,
            'transaction_time' => '09:00:00',
            'description' => 'Tagihan Masa Depan',
            'category_id' => $this->category->id,
            'status' => 'posted',
            'created_by' => $this->user->id,
            'version' => 1,
        ]);
        $txFuture->entries()->create(['account_id' => $this->account->id, 'amount_signed' => -200000]);

        // 4. Transaksi void (batal) - TIDAK BOLEH masuk ke Transaksi Terkini
        $txVoid = FinancialTransaction::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'transaction_date' => $today,
            'transaction_time' => '08:00:00',
            'description' => 'Transaksi Batal',
            'category_id' => $this->category->id,
            'status' => 'void',
            'created_by' => $this->user->id,
            'version' => 1,
        ]);
        $txVoid->entries()->create(['account_id' => $this->account->id, 'amount_signed' => -30000]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get('/dashboard');

        $response->assertOk();

        $recent = $response->viewData('recentTransactions');

        $this->assertTrue($recent->contains('id', $txToday->id), 'Transaksi hari ini harus muncul di transaksi terkini');
        $this->assertTrue($recent->contains('id', $txPast->id), 'Transaksi kemarin harus muncul di transaksi terkini');
        $this->assertFalse($recent->contains('id', $txFuture->id), 'Transaksi mendatang tidak boleh muncul di transaksi terkini');
        $this->assertFalse($recent->contains('id', $txVoid->id), 'Transaksi batal (void) tidak boleh muncul di transaksi terkini');
    }

    public function test_recurring_dashboard_summary_maps_due_date_amount_and_status_correctly(): void
    {
        $tz = 'Asia/Jakarta';
        $today = Carbon::now($tz);

        // Overdue schedule
        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Langganan Hosting Overdue',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'monthly',
            'start_date' => $today->copy()->subMonths(2)->toDateString(),
            'next_due_date' => $today->copy()->subDays(2)->toDateString(),
            'amount' => 150000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        // Due today schedule
        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Tagihan Internet Hari Ini',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'monthly',
            'start_date' => $today->copy()->subMonths(1)->toDateString(),
            'next_due_date' => $today->toDateString(),
            'amount' => 350000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        // Upcoming schedule in 3 days
        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Langganan Spotify Mendatang',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'monthly',
            'start_date' => $today->toDateString(),
            'next_due_date' => $today->copy()->addDays(3)->toDateString(),
            'amount' => 55000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        $summary = app(RecurringService::class)->getDashboardSummary($this->space);

        $this->assertEquals(1, $summary['overdue_count']);
        $this->assertEquals(1, $summary['due_today_count']);
        $this->assertEquals(1, $summary['upcoming_count']);
        $this->assertCount(3, $summary['items']);

        $statuses = array_column($summary['items'], 'status');
        $this->assertContains('overdue', $statuses);
        $this->assertContains('due_today', $statuses);
        $this->assertContains('upcoming', $statuses);

        foreach ($summary['items'] as $item) {
            $this->assertArrayHasKey('id', $item);
            $this->assertArrayHasKey('name', $item);
            $this->assertArrayHasKey('due_date', $item);
            $this->assertArrayHasKey('amount', $item);
            $this->assertArrayHasKey('status', $item);
            $this->assertNotEmpty($item['due_date']);
        }
    }

    public function test_installment_amount_accessor_returns_total_amount(): void
    {
        $creditCard = app(CreditService::class)->createCreditAccount($this->space, [
            'name' => 'BCA Visa',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
            'billing_cycle_day' => 15,
            'due_day' => 5,
        ]);

        $plan = app(CreditService::class)->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditCard->id,
            'category_id' => $this->category->id,
            'name' => 'Smartphone',
            'total_amount' => 3000000,
            'tenor' => 3,
            'start_date' => now()->toDateString(),
        ]);

        $inst = $plan->installments()->first();

        $this->assertNotNull($inst);
        $this->assertEquals($inst->total_amount, $inst->amount);
        $this->assertGreaterThan(0, $inst->amount);
    }

    public function test_dashboard_accounts_widget_displays_available_limit_for_credit_card_and_kewajiban_for_loans(): void
    {
        $creditCard = app(CreditService::class)->createCreditAccount($this->space, [
            'name' => 'BCA Blibli Tiket',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
            'billing_cycle_day' => 20,
            'due_day' => 10,
        ]);

        $loanAccount = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Erwin (Kewajiban)',
            'type' => 'loan',
            'opening_balance' => -1000000,
            'opened_on' => '2026-01-01',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Sisa Limit', false);
        $response->assertSee('5.000.000', false);
        $response->assertSee('Kewajiban', false);
        $response->assertSee('1.000.000', false);
        $response->assertSee('Sisa Hutang', false);
    }

    public function test_dashboard_renders_active_goals_with_progress_percentage(): void
    {
        Goal::create([
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
            'name' => 'Dana Darurat',
            'target_amount' => 10000000,
            'current_amount' => 2500000,
            'start_date' => '2026-11-01',
            'target_date' => '2027-06-01',
            'status' => 'active',
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Dana Darurat', false);
        $response->assertSee('2.500.000', false);
        $response->assertSee('10.000.000', false);
        $response->assertSee('width: 25%', false);
    }

    public function test_dashboard_renders_upcoming_30_days_timeline_events(): void
    {
        $today = Carbon::now('Asia/Jakarta');

        // 1. Recurring expense due in 5 days (inside 30 days window)
        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Langganan Netflix',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'monthly',
            'start_date' => $today->toDateString(),
            'next_due_date' => $today->copy()->addDays(5)->toDateString(),
            'amount' => 186000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        // 2. Planned Income expected in 12 days (inside 30 days window)
        PlannedIncome::create([
            'space_id' => $this->space->id,
            'title' => 'Project Freelance Desain',
            'amount' => 3500000,
            'expected_date' => $today->copy()->addDays(12)->toDateString(),
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'status' => 'planned',
            'created_by' => $this->user->id,
        ]);

        // 3. Short Plan planned in 20 days (inside 30 days window)
        ShortPlan::create([
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'title' => 'Beli Meja Ergonomis',
            'planned_amount' => 1200000,
            'target_date' => $today->copy()->addDays(20)->toDateString(),
            'priority' => 'medium',
            'status' => 'planned',
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
        ]);

        // 4. Recurring expense due in 45 days (OUTSIDE 30 days window)
        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Tagihan Hosting Tahunan',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'yearly',
            'start_date' => $today->toDateString(),
            'next_due_date' => $today->copy()->addDays(45)->toDateString(),
            'amount' => 1500000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $response->assertOk();

        // View data assertions
        $events = $response->viewData('timelineEvents');
        $projection = $response->viewData('timelineProjection');

        $this->assertNotEmpty($events);
        $this->assertNotNull($projection);

        $titles = array_column($events, 'title');
        $this->assertContains('Langganan Netflix', $titles);
        $this->assertContains('Project Freelance Desain', $titles);
        $this->assertContains('Beli Meja Ergonomis', $titles);
        $this->assertNotContains('Tagihan Hosting Tahunan', $titles);

        // HTML assertions
        $response->assertSee('Timeline 30 Hari Mendatang', false);
        $response->assertSee('Langganan Netflix', false);
        $response->assertSee('Project Freelance Desain', false);
        $response->assertSee('Beli Meja Ergonomis', false);
        $response->assertDontSee('Tagihan Hosting Tahunan', false);
        $response->assertSee('Estimasi Masuk', false);
        $response->assertSee('Estimasi Keluar', false);
        $response->assertSee('Perubahan Bersih', false);
    }

    public function test_dashboard_displays_empty_state_when_no_upcoming_timeline_events(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Timeline 30 Hari Mendatang', false);
        $response->assertSee('Tidak Ada Event Terjadwal', false);
    }

    public function test_dashboard_displays_overdue_schedules_in_timeline(): void
    {
        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $dueDate = $today->copy()->subDays(4);

        RecurringSchedule::create([
            'space_id' => $this->space->id,
            'type' => 'expense',
            'name' => 'Spotify Telat Bayar',
            'category_id' => $this->category->id,
            'source_account_id' => $this->account->id,
            'frequency' => 'monthly',
            'anchor_day' => $dueDate->day,
            'start_date' => $dueDate->copy()->subMonthNoOverflow()->toDateString(),
            'next_due_date' => $dueDate->toDateString(),
            'amount' => 55000,
            'status' => 'active',
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $response->assertOk();

        $overdueCount = $response->viewData('overdueScheduleCount');
        $this->assertEquals(1, $overdueCount);

        $events = $response->viewData('timelineEvents');
        $this->assertNotEmpty($events);

        $overdueEvents = array_filter($events, fn ($e) => ! empty($e['is_overdue']));
        $this->assertCount(1, $overdueEvents);
        $this->assertEquals('Spotify Telat Bayar', reset($overdueEvents)['title']);

        $response->assertSee('Spotify Telat Bayar', false);
        $response->assertSee('Jatuh Tempo', false);
        $response->assertSee('Sudah Jatuh Tempo', false);
    }

    public function test_sidebar_settings_group_collapses_on_dashboard_and_auto_expands_on_settings_route(): void
    {
        $dashboardResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertDontSee('JENIS RUANG', false);
        $dashboardResponse->assertDontSee('animate-pulse', false);
        $dashboardResponse->assertSee('class="sidebar-nav-details"', false);
        $this->assertDoesNotMatchRegularExpression(
            '/<details\s+class="sidebar-nav-details"[^>]*\bopen\b/',
            $dashboardResponse->getContent()
        );

        $categoriesResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('categories.index'));

        $categoriesResponse->assertOk();
        $this->assertMatchesRegularExpression(
            '/<details\s+class="sidebar-nav-details"[^>]*\bopen\b/',
            $categoriesResponse->getContent()
        );
    }

    public function test_confirm_dialog_is_mounted_and_views_omit_native_confirm_and_chart_cdn(): void
    {
        $accountsResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('accounts.index'));

        $accountsResponse->assertOk();
        $accountsResponse->assertSee('id="arusConfirmModal"', false);
        $accountsResponse->assertSee('data-confirm-message=', false);
        $accountsResponse->assertDontSee('onsubmit="return confirm(', false);

        $reportsResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('reports.index'));

        $reportsResponse->assertOk();
        $reportsResponse->assertDontSee('cdn.jsdelivr.net/npm/chart.js', false);

        $projectionsResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('projections.index'));

        $projectionsResponse->assertOk();
        $projectionsResponse->assertDontSee('cdn.jsdelivr.net/npm/chart.js', false);
    }
}
