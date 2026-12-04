<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountOpeningBalanceLog;
use App\Models\ActivityLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\CreditFacility;
use App\Models\FinancialSimulation;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Member;
use App\Models\PlannedIncome;
use App\Models\RecurringOccurrence;
use App\Models\RecurringSchedule;
use App\Models\Reminder;
use App\Models\ReminderLog;
use App\Models\ShortPlan;
use App\Models\ShortPlanItem;
use App\Models\Space;
use App\Models\TransactionRule;
use App\Models\TransactionSplit;
use App\Models\User;
use App\Services\CreditService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DataCleanTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    private Space $spaceA;

    private Space $spaceB;

    private Account $bca;

    private Category $foodCategory;

    private Member $memberMe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create([
            'name' => 'Owner A',
            'email' => 'ownerA@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->spaceA = Space::create([
            'name' => 'Ruang Utama A',
            'type' => 'personal',
            'owner_id' => $this->userA->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceA->members()->attach($this->userA->id, ['role' => 'owner', 'status' => 'active']);
        $this->spaceA->createDefaultCategories();

        $this->userB = User::factory()->create([
            'name' => 'Owner B',
            'email' => 'ownerB@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->spaceB = Space::create([
            'name' => 'Ruang B',
            'type' => 'personal',
            'owner_id' => $this->userB->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceB->members()->attach($this->userB->id, ['role' => 'owner', 'status' => 'active']);

        $this->bca = Account::create([
            'space_id' => $this->spaceA->id,
            'name' => 'BCA',
            'type' => 'bank',
            'opening_balance' => 10000000,
            'opened_on' => '2026-01-01',
        ]);

        $this->foodCategory = Category::where('space_id', $this->spaceA->id)
            ->where('name', 'Makanan & Minuman')
            ->first() ?? Category::create([
                'space_id' => $this->spaceA->id,
                'name' => 'Makanan & Minuman',
                'type' => 'expense',
            ]);

        $this->memberMe = Member::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Me',
            'color' => '#1B4D3E',
            'created_by' => $this->userA->id,
        ]);
    }

    public function test_profile_page_renders_all_clean_data_module_checkboxes(): void
    {
        $response = $this->actingAs($this->userA)->get('/profile');

        $response->assertStatus(200);
        $response->assertSee('name="transactions"', false);
        $response->assertSee('name="budgets"', false);
        $response->assertSee('name="recurring"', false);
        $response->assertSee('name="credit"', false);
        $response->assertSee('name="goals"', false);
        $response->assertSee('name="short_plans"', false);
        $response->assertSee('name="planned_incomes"', false);
        $response->assertSee('name="simulations"', false);
        $response->assertSee('name="transaction_rules"', false);
        $response->assertSee('name="reminders"', false);
        $response->assertSee('name="activity_logs"', false);
        $response->assertSee('name="reset_account_balances"', false);
        $response->assertSee('name="accounts"', false);
        $response->assertSee('name="members"', false);
        $response->assertSee('name="reset_categories"', false);
    }

    public function test_user_can_clean_transactions_only(): void
    {
        $txService = app(TransactionService::class);
        $tx = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 50000,
            'transaction_date' => '2026-05-10',
            'description' => 'Makan Bakso',
            'member_id' => $this->memberMe->id,
        ]);

        $this->assertDatabaseHas('financial_transactions', ['id' => $tx->id]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'transactions' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseMissing('financial_transactions', ['id' => $tx->id]);
        $this->assertDatabaseHas('accounts', ['id' => $this->bca->id]);
        $this->assertDatabaseHas('categories', ['id' => $this->foodCategory->id]);
        $this->assertDatabaseHas('members', ['id' => $this->memberMe->id]);
    }

    public function test_user_can_clean_budgets_only(): void
    {
        $budget = Budget::create([
            'space_id' => $this->spaceA->id,
            'category_id' => $this->foodCategory->id,
            'year' => 2026,
            'month' => 5,
            'limit_amount' => 1500000,
        ]);

        $this->assertDatabaseHas('budgets', ['id' => $budget->id]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'budgets' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseMissing('budgets', ['id' => $budget->id]);
        $this->assertDatabaseHas('categories', ['id' => $this->foodCategory->id]);
    }

    public function test_user_can_clean_recurring_schedules_only(): void
    {
        $recurring = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Langganan Netflix',
            'category_id' => $this->foodCategory->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 10,
            'start_date' => '2026-01-10',
            'next_due_date' => '2026-01-10',
            'amount' => 186000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $this->assertDatabaseHas('recurring_schedules', ['id' => $recurring->id]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'recurring' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseMissing('recurring_schedules', ['id' => $recurring->id]);
    }

    public function test_user_can_clean_all_data_in_space(): void
    {
        $txService = app(TransactionService::class);
        $tx = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 100000,
            'transaction_date' => '2026-05-10',
            'description' => 'Makan',
        ]);

        $budget = Budget::create([
            'space_id' => $this->spaceA->id,
            'category_id' => $this->foodCategory->id,
            'year' => 2026,
            'month' => 5,
            'limit_amount' => 1500000,
        ]);

        $creditService = app(CreditService::class);
        $creditAccount = $creditService->createCreditAccount($this->spaceA, [
            'name' => 'Kartu Kredit BCA',
            'type' => 'credit_card',
            'credit_limit' => 20000000,
            'billing_cycle_day' => 10,
            'due_day' => 25,
        ]);

        $plan = $creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->foodCategory->id,
            'member_id' => $this->memberMe->id,
            'name' => 'Laptop Kerja',
            'total_amount' => 6000000,
            'tenor' => 3,
            'start_date' => '2026-05-01',
        ]);

        $firstInstallment = $plan->installments()->orderBy('installment_number')->firstOrFail();
        $creditService->payInstallment($this->spaceA, $this->userA, $firstInstallment, [
            'source_account_id' => $this->bca->id,
            'payment_date' => '2026-05-15',
        ]);

        $creditService->recordCreditDebitNote($this->spaceA, $this->userA, [
            'credit_account_id' => $creditAccount->id,
            'installment_plan_id' => $plan->id,
            'type' => 'debit_note',
            'amount' => 50000,
            'note_date' => '2026-05-16',
            'description' => 'Biaya admin cicilan',
        ]);

        $goal = Goal::create([
            'space_id' => $this->spaceA->id,
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'name' => 'Dana Darurat',
            'target_amount' => 10000000,
            'current_amount' => 1000000,
            'start_date' => '2026-01-01',
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $contribution = GoalContribution::create([
            'space_id' => $this->spaceA->id,
            'goal_id' => $goal->id,
            'user_id' => $this->userA->id,
            'member_id' => $this->memberMe->id,
            'financial_transaction_id' => $tx->id,
            'type' => 'deposit',
            'amount' => 1000000,
            'contribution_date' => '2026-05-10',
            'created_by' => $this->userA->id,
        ]);

        $reminder = Reminder::create([
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'title' => 'Bayar Tagihan Listrik',
            'type' => 'bill_payment',
            'channel' => 'email',
            'amount' => 350000,
            'due_date' => '2026-05-20',
            'frequency' => 'monthly',
            'is_active' => true,
        ]);

        $reminderLog = ReminderLog::create([
            'reminder_id' => $reminder->id,
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'channel' => 'email',
            'recipient' => $this->userA->email,
            'title' => $reminder->title,
            'content' => 'Pengingat tagihan',
            'status' => 'sent',
        ]);

        AccountOpeningBalanceLog::create([
            'account_id' => $this->bca->id,
            'actor_id' => $this->userA->id,
            'old_opening_balance' => 5000000,
            'new_opening_balance' => 10000000,
            'old_opened_on' => '2026-01-01',
            'new_opened_on' => '2026-01-01',
            'reason' => 'Penyesuaian awal',
        ]);

        $recurring = RecurringSchedule::create([
            'space_id' => $this->spaceA->id,
            'type' => 'expense',
            'name' => 'Internet Bulanan',
            'category_id' => $this->foodCategory->id,
            'source_account_id' => $this->bca->id,
            'frequency' => 'monthly',
            'anchor_day' => 10,
            'start_date' => '2026-01-10',
            'next_due_date' => '2026-06-10',
            'amount' => 300000,
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        RecurringOccurrence::create([
            'recurring_schedule_id' => $recurring->id,
            'space_id' => $this->spaceA->id,
            'due_date' => '2026-05-10',
            'transaction_id' => $tx->id,
            'status' => 'confirmed',
        ]);

        TransactionSplit::create([
            'transaction_id' => $tx->id,
            'space_id' => $this->spaceA->id,
            'category_id' => $this->foodCategory->id,
            'member_id' => $this->memberMe->id,
            'amount' => 100000,
            'notes' => 'Split test',
        ]);

        $facility = CreditFacility::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Fasilitas BCA',
            'total_limit' => 25000000,
        ]);

        $shortPlan = ShortPlan::create([
            'space_id' => $this->spaceA->id,
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'member_id' => $this->memberMe->id,
            'financial_transaction_id' => $tx->id,
            'title' => 'Belanja Mingguan',
            'planned_amount' => 250000,
            'status' => 'planned',
            'created_by' => $this->userA->id,
        ]);

        ShortPlanItem::create([
            'space_id' => $this->spaceA->id,
            'short_plan_id' => $shortPlan->id,
            'title' => 'Beras',
            'estimated_amount' => 150000,
        ]);

        $plannedIncome = PlannedIncome::create([
            'space_id' => $this->spaceA->id,
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'member_id' => $this->memberMe->id,
            'title' => 'Proyek Freelance',
            'amount' => 3000000,
            'expected_date' => '2026-05-25',
            'status' => 'planned',
            'created_by' => $this->userA->id,
        ]);

        $simulation = FinancialSimulation::create([
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'title' => 'Beli Motor',
            'scenario_type' => 'asset_purchase',
            'parameters' => ['price' => 20000000],
            'results' => ['feasible' => true],
        ]);

        $rule = TransactionRule::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Auto Kopi',
            'keyword' => 'kopi',
            'account_id' => $this->bca->id,
            'action_category_id' => $this->foodCategory->id,
            'action_member_id' => $this->memberMe->id,
            'created_by' => $this->userA->id,
        ]);

        $oldLog = ActivityLog::create([
            'space_id' => $this->spaceA->id,
            'actor_id' => $this->userA->id,
            'actor_name' => $this->userA->name,
            'module' => 'transactions',
            'action' => 'created',
            'event' => 'transactions.created',
            'description' => 'Log lama sebelum wipe',
        ]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'all' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseMissing('financial_transactions', ['id' => $tx->id]);
        $this->assertDatabaseCount('transaction_entries', 0);
        $this->assertDatabaseCount('transaction_revisions', 0);
        $this->assertDatabaseCount('transaction_splits', 0);
        $this->assertDatabaseMissing('budgets', ['id' => $budget->id]);
        $this->assertDatabaseMissing('accounts', ['id' => $this->bca->id]);
        $this->assertDatabaseMissing('accounts', ['id' => $creditAccount->account_id]);
        $this->assertDatabaseCount('account_opening_balance_logs', 0);
        $this->assertDatabaseMissing('members', ['id' => $this->memberMe->id]);
        $this->assertDatabaseMissing('credit_accounts', ['id' => $creditAccount->id]);
        $this->assertDatabaseMissing('credit_facilities', ['id' => $facility->id]);
        $this->assertDatabaseMissing('installment_plans', ['id' => $plan->id]);
        $this->assertDatabaseCount('installments', 0);
        $this->assertDatabaseCount('credit_payments', 0);
        $this->assertDatabaseCount('credit_debit_notes', 0);
        $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
        $this->assertDatabaseMissing('goal_contributions', ['id' => $contribution->id]);
        $this->assertDatabaseMissing('short_plans', ['id' => $shortPlan->id]);
        $this->assertDatabaseCount('short_plan_items', 0);
        $this->assertDatabaseMissing('planned_incomes', ['id' => $plannedIncome->id]);
        $this->assertDatabaseMissing('financial_simulations', ['id' => $simulation->id]);
        $this->assertDatabaseMissing('transaction_rules', ['id' => $rule->id]);
        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        $this->assertDatabaseMissing('reminder_logs', ['id' => $reminderLog->id]);
        $this->assertDatabaseMissing('activity_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseMissing('recurring_schedules', ['id' => $recurring->id]);
        $this->assertDatabaseCount('recurring_occurrences', 0);
        $this->assertTrue(Category::where('space_id', $this->spaceA->id)->count() > 0);
    }

    public function test_user_can_clean_all_modules_via_individual_checkboxes(): void
    {
        $txService = app(TransactionService::class);
        $tx = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 75000,
            'transaction_date' => '2026-05-10',
            'description' => 'Kopi',
        ]);

        $creditService = app(CreditService::class);
        $creditAccount = $creditService->createCreditAccount($this->spaceA, [
            'name' => 'Kartu Kredit Mandiri',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
        ]);
        $plan = $creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->foodCategory->id,
            'name' => 'Monitor',
            'total_amount' => 2000000,
            'tenor' => 2,
            'start_date' => '2026-05-01',
        ]);

        $goal = Goal::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Liburan',
            'target_amount' => 5000000,
            'current_amount' => 0,
            'start_date' => '2026-05-01',
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $reminder = Reminder::create([
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'title' => 'Cek Anggaran',
            'type' => 'custom',
            'channel' => 'email',
            'frequency' => 'once',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'transactions' => 1,
                'budgets' => 1,
                'recurring' => 1,
                'credit' => 1,
                'goals' => 1,
                'short_plans' => 1,
                'planned_incomes' => 1,
                'simulations' => 1,
                'transaction_rules' => 1,
                'reminders' => 1,
                'activity_logs' => 1,
                'reset_account_balances' => 1,
                'accounts' => 1,
                'members' => 1,
                'reset_categories' => 1,
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('financial_transactions', ['id' => $tx->id]);
        $this->assertDatabaseMissing('credit_accounts', ['id' => $creditAccount->id]);
        $this->assertDatabaseMissing('installment_plans', ['id' => $plan->id]);
        $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        $this->assertDatabaseCount('accounts', 0);
        $this->assertDatabaseCount('members', 0);
    }

    public function test_user_can_clean_goals_and_reminders_independently(): void
    {
        $goal = Goal::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Dana Pendidikan',
            'target_amount' => 15000000,
            'current_amount' => 500000,
            'start_date' => '2026-05-01',
            'status' => 'active',
            'created_by' => $this->userA->id,
        ]);

        $contribution = GoalContribution::create([
            'space_id' => $this->spaceA->id,
            'goal_id' => $goal->id,
            'user_id' => $this->userA->id,
            'type' => 'deposit',
            'amount' => 500000,
            'contribution_date' => '2026-05-02',
            'created_by' => $this->userA->id,
        ]);

        $reminder = Reminder::create([
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'title' => 'Bayar Pajak',
            'type' => 'bill_payment',
            'channel' => 'email',
            'frequency' => 'once',
            'is_active' => true,
        ]);

        $log = ReminderLog::create([
            'reminder_id' => $reminder->id,
            'space_id' => $this->spaceA->id,
            'user_id' => $this->userA->id,
            'channel' => 'email',
            'recipient' => $this->userA->email,
            'title' => $reminder->title,
            'content' => 'Isi pengingat',
            'status' => 'sent',
        ]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'goals' => 1,
                'reminders' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseMissing('goals', ['id' => $goal->id]);
        $this->assertDatabaseMissing('goal_contributions', ['id' => $contribution->id]);
        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        $this->assertDatabaseMissing('reminder_logs', ['id' => $log->id]);
        $this->assertDatabaseHas('accounts', ['id' => $this->bca->id]);
    }

    public function test_reset_account_balances_clears_opening_balance_and_logs(): void
    {
        $log = AccountOpeningBalanceLog::create([
            'account_id' => $this->bca->id,
            'actor_id' => $this->userA->id,
            'old_opening_balance' => 1000000,
            'new_opening_balance' => 10000000,
            'old_opened_on' => '2026-01-01',
            'new_opened_on' => '2026-01-01',
            'reason' => 'Audit awal',
        ]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'reset_account_balances' => 1,
            ]);

        $response->assertRedirect('/profile');
        $this->assertDatabaseHas('accounts', [
            'id' => $this->bca->id,
            'opening_balance' => 0,
        ]);
        $this->assertDatabaseMissing('account_opening_balance_logs', ['id' => $log->id]);
    }

    public function test_cleaning_credit_with_existing_credit_transactions_requires_transactions_option(): void
    {
        $creditService = app(CreditService::class);
        $creditAccount = $creditService->createCreditAccount($this->spaceA, [
            'name' => 'Paylater',
            'type' => 'paylater',
            'credit_limit' => 5000000,
        ]);
        $creditService->recordCreditPurchase($this->spaceA, $this->userA, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->foodCategory->id,
            'name' => 'Headset',
            'total_amount' => 500000,
            'tenor' => 2,
            'start_date' => '2026-05-01',
        ]);

        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'credit' => 1,
            ]);

        $response->assertSessionHasErrors('credit');
        $this->assertDatabaseHas('credit_accounts', ['id' => $creditAccount->id]);
    }

    public function test_clean_data_requires_valid_password(): void
    {
        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'wrong-password',
                'transactions' => 1,
            ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_user_cannot_clean_data_of_unowned_space(): void
    {
        $response = $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceB->id,
                'password' => 'secret123',
                'transactions' => 1,
            ]);

        $response->assertStatus(403);
    }

    public function test_cleaning_space_a_does_not_affect_space_b(): void
    {
        $accountB = Account::create([
            'space_id' => $this->spaceB->id,
            'name' => 'Mandiri B',
            'type' => 'bank',
            'opening_balance' => 5000000,
            'opened_on' => '2026-01-01',
        ]);

        $catB = Category::create([
            'space_id' => $this->spaceB->id,
            'name' => 'Operasional B',
            'type' => 'expense',
        ]);

        $txService = app(TransactionService::class);
        $txB = $txService->recordExpense($this->spaceB, $this->userB, [
            'account_id' => $accountB->id,
            'category_id' => $catB->id,
            'amount' => 750000,
            'transaction_date' => '2026-05-12',
            'description' => 'Operasional B',
        ]);

        $this->actingAs($this->userA)
            ->post('/profile/clean-data', [
                'space_id' => $this->spaceA->id,
                'password' => 'secret123',
                'all' => 1,
            ]);

        $this->assertDatabaseHas('financial_transactions', ['id' => $txB->id]);
        $this->assertDatabaseHas('accounts', ['id' => $accountB->id]);
    }

    public function test_google_sso_user_without_password_can_clean_data_using_exact_space_name(): void
    {
        $ssoUser = User::factory()->create([
            'name' => 'Google SSO Owner',
            'email' => 'sso-owner@example.com',
            'has_password' => false,
            'google_id' => 'google-sso-001',
        ]);

        $ssoSpace = Space::create([
            'name' => 'Ruang Keluarga SSO',
            'type' => 'personal',
            'owner_id' => $ssoUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $ssoSpace->members()->attach($ssoUser->id, ['role' => 'owner', 'status' => 'active']);
        $ssoSpace->createDefaultCategories();

        $ssoAccount = Account::create([
            'space_id' => $ssoSpace->id,
            'name' => 'Bank SSO',
            'type' => 'bank',
            'opening_balance' => 1000000,
            'opened_on' => '2026-01-01',
        ]);

        $ssoCategory = Category::where('space_id', $ssoSpace->id)->first();
        $txService = app(TransactionService::class);
        $tx = $txService->recordExpense($ssoSpace, $ssoUser, [
            'account_id' => $ssoAccount->id,
            'category_id' => $ssoCategory->id,
            'amount' => 75000,
            'transaction_date' => '2026-05-15',
            'description' => 'Transaksi SSO',
        ]);

        $profileResponse = $this->actingAs($ssoUser)
            ->withSession(['active_space_id' => $ssoSpace->id])
            ->get('/profile');

        $profileResponse->assertStatus(200);
        $profileResponse->assertSee('name="confirm_space_name"', false);
        $profileResponse->assertDontSee('id="cleanPassword"', false);

        $cleanResponse = $this->actingAs($ssoUser)
            ->post('/profile/clean-data', [
                'space_id' => $ssoSpace->id,
                'confirm_space_name' => 'Ruang Keluarga SSO',
                'transactions' => 1,
            ]);

        $cleanResponse->assertRedirect('/profile');
        $cleanResponse->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('financial_transactions', ['id' => $tx->id]);
    }

    public function test_google_sso_user_fails_clean_data_when_space_name_confirmation_mismatches_or_empty(): void
    {
        $ssoUser = User::factory()->create([
            'name' => 'Google SSO Owner Two',
            'email' => 'sso-owner-2@example.com',
            'has_password' => false,
            'google_id' => 'google-sso-002',
        ]);

        $ssoSpace = Space::create([
            'name' => 'Ruang Pribadi SSO',
            'type' => 'personal',
            'owner_id' => $ssoUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $ssoSpace->members()->attach($ssoUser->id, ['role' => 'owner', 'status' => 'active']);
        $ssoSpace->createDefaultCategories();

        $ssoAccount = Account::create([
            'space_id' => $ssoSpace->id,
            'name' => 'Bank SSO 2',
            'type' => 'bank',
            'opening_balance' => 1000000,
            'opened_on' => '2026-01-01',
        ]);

        $ssoCategory = Category::where('space_id', $ssoSpace->id)->first();
        $txService = app(TransactionService::class);
        $tx = $txService->recordExpense($ssoSpace, $ssoUser, [
            'account_id' => $ssoAccount->id,
            'category_id' => $ssoCategory->id,
            'amount' => 45000,
            'transaction_date' => '2026-05-16',
            'description' => 'Transaksi Tetap Aman',
        ]);

        $emptyResponse = $this->actingAs($ssoUser)
            ->post('/profile/clean-data', [
                'space_id' => $ssoSpace->id,
                'transactions' => 1,
            ]);

        $emptyResponse->assertSessionHasErrors('confirm_space_name');
        $this->assertDatabaseHas('financial_transactions', ['id' => $tx->id]);

        $mismatchResponse = $this->actingAs($ssoUser)
            ->post('/profile/clean-data', [
                'space_id' => $ssoSpace->id,
                'confirm_space_name' => 'Salah Nama Ruang',
                'transactions' => 1,
            ]);

        $mismatchResponse->assertSessionHasErrors('confirm_space_name');
        $this->assertDatabaseHas('financial_transactions', ['id' => $tx->id]);
    }
}
