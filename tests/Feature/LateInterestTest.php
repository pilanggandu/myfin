<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\FinancialTransaction;
use App\Models\RecurringSchedule;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use App\Services\RecurringService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LateInterestTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Space $space;

    protected Account $bankAccount;

    protected Account $savingsAccount;

    protected Category $expenseCategory;

    protected CreditService $creditService;

    protected RecurringService $recurringService;

    protected TransactionService $transactionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->space = Space::create([
            'name' => 'Ruang Pribadi',
            'type' => 'personal',
            'owner_id' => $this->user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->space->spaceMembers()->create([
            'user_id' => $this->user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->bankAccount = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Bank BCA',
            'type' => 'bank',
            'opening_balance' => 10000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->savingsAccount = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Tabungan Darurat',
            'type' => 'bank',
            'opening_balance' => 2000000,
            'opened_on' => '2026-01-01',
        ]);

        $this->expenseCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Tagihan & Cicilan',
            'type' => 'expense',
        ]);

        $this->creditService = app(CreditService::class);
        $this->recurringService = app(RecurringService::class);
        $this->transactionService = app(TransactionService::class);
    }

    public function test_credit_account_stores_and_updates_late_interest_configuration_with_indonesian_comma(): void
    {
        $storeResp = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'SPayLater',
                'type' => 'paylater',
                'credit_limit' => 5000000,
                'billing_cycle_day' => 25,
                'due_day' => 5,
                'late_interest_type' => 'daily',
                'late_interest_rate' => '0,25',
                'late_grace_days' => 2,
            ]);

        $storeResp->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $creditAccount = CreditAccount::where('name', 'SPayLater')->firstOrFail();
        $this->assertSame('daily', $creditAccount->late_interest_type);
        $this->assertEquals(0.25, $creditAccount->late_interest_rate);
        $this->assertSame(2, $creditAccount->late_grace_days);
        $this->assertSame('Bunga telat 0,25% per hari (tenggang 2 hr)', $creditAccount->lateInterestRuleLabel());

        $updateResp = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('credit.accounts.update', $creditAccount), [
                'name' => 'SPayLater Updated',
                'type' => 'paylater',
                'credit_limit' => 5000000,
                'billing_cycle_day' => 25,
                'due_day' => 5,
                'late_interest_type' => 'monthly',
                'late_interest_rate' => '5',
                'late_grace_days' => 0,
            ]);

        $updateResp->assertRedirect(route('credit.index', ['tab' => 'accounts']));
        $creditAccount->refresh();
        $this->assertSame('monthly', $creditAccount->late_interest_type);
        $this->assertEquals(5.0, $creditAccount->late_interest_rate);
        $this->assertSame(0, $creditAccount->late_grace_days);
    }

    public function test_installment_payment_past_due_charges_daily_late_interest_and_keeps_liability_accurate(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'PayLater Harian',
            'type' => 'paylater',
            'credit_limit' => 5000000,
            'late_interest_type' => 'daily',
            'late_interest_rate' => 0.5, // 0.5% per hari
            'late_grace_days' => 2,
        ]);

        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Beli Monitor',
            'total_amount' => 1000000,
            'tenor' => 2,
            'start_date' => '2026-10-01',
            'first_due_date' => '2026-11-01',
        ]);

        $inst1 = $plan->installments[0]; // due 2026-11-01, principal 500.000
        $inst2 = $plan->installments[1]; // due 2026-12-01, principal 500.000

        // Pay inst1 on 2026-11-03 (2 days late, within 2 grace days => 0 late interest)
        $paymentOnGrace = $this->creditService->payInstallment($this->space, $this->user, $inst1, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-11-03',
        ]);

        $this->assertEquals(0, $paymentOnGrace->late_interest_amount);
        $this->assertEquals(9500000, $this->bankAccount->currentBalance());
        $this->assertEquals(500000, $creditAccount->currentLiability());

        // Pay inst2 on 2026-12-07 (6 days late - 2 grace days = 4 chargeable days)
        // 0.5% * 4 days * 500,000 = 10,000
        $paymentLate = $this->creditService->payInstallment($this->space, $this->user, $inst2, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-12-07',
        ]);

        $this->assertEquals(10000, $paymentLate->late_interest_amount);
        $this->assertEquals(510000, $paymentLate->total_amount);

        // Bank drops by 510,000 (9,500,000 - 510,000 = 8,990,000)
        $this->assertEquals(8990000, $this->bankAccount->currentBalance());
        // Credit liability drops by exact principal 500,000 => 0
        $this->assertEquals(0, $creditAccount->currentLiability());

        $inst2->refresh();
        $this->assertEquals(10000, $inst2->late_interest_amount);
        $this->assertEquals(510000, $inst2->total_amount);

        $tx = FinancialTransaction::findOrFail($paymentLate->transaction_id);
        $this->assertEquals(10000, (float) $tx->fee_amount);
        $this->assertEquals(500000, $tx->totalAmount());
        $this->assertEquals(510000, $tx->totalDeductedFromSource());

        // Voiding paymentLate must restore bank balance, credit liability, and reset inst2 late_interest_amount
        $this->transactionService->voidTransaction($tx, $this->user, 'Uji batal');

        $inst2->refresh();
        $this->assertTrue($inst2->isPending());
        $this->assertEquals(0, $inst2->late_interest_amount);
        $this->assertEquals(500000, $inst2->total_amount);
        $this->assertEquals(9500000, $this->bankAccount->currentBalance());
        $this->assertEquals(500000, $creditAccount->currentLiability());
    }

    public function test_installment_payment_supports_manual_override_and_waive_via_http(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Kartu Kredit Telat',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
            'late_interest_type' => 'fixed_once',
            'late_interest_rate' => 5, // 5% flat sekali telat
            'late_grace_days' => 0,
        ]);

        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Beli Kamera',
            'total_amount' => 2000000,
            'tenor' => 2,
            'start_date' => '2026-10-01',
            'first_due_date' => '2026-11-01',
        ]);

        $inst1 = $plan->installments[0]; // 1.000.000
        $inst2 = $plan->installments[1]; // 1.000.000

        // Waive late interest on inst1 despite being late
        $respWaive = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.installments.pay', $inst1), [
                'source_account_id' => $this->bankAccount->id,
                'amount' => 1000000,
                'payment_date' => '2026-11-10',
                'waive_late_interest' => '1',
            ]);

        $respWaive->assertRedirect(route('credit.plans.show', $plan));
        $inst1->refresh();
        $this->assertEquals(0, $inst1->late_interest_amount);
        $this->assertEquals(9000000, $this->bankAccount->currentBalance());

        // Manual override late_interest_amount to Rp 25.000 on inst2 (instead of auto 50.000)
        $respOverride = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.installments.pay', $inst2), [
                'source_account_id' => $this->bankAccount->id,
                'amount' => 1000000,
                'payment_date' => '2026-12-10',
                'late_interest_amount' => '25000',
            ]);

        $respOverride->assertRedirect(route('credit.plans.show', $plan));
        $inst2->refresh();
        $this->assertEquals(25000, $inst2->late_interest_amount);
        $this->assertEquals(7975000, $this->bankAccount->currentBalance());
        $this->assertEquals(0, $creditAccount->currentLiability());
    }

    public function test_pay_bill_and_early_payoff_charge_monthly_late_interest_for_overdue_installments(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Pinjaman Bulanan',
            'type' => 'loan',
            'credit_limit' => 10000000,
            'late_interest_type' => 'monthly',
            'late_interest_rate' => 2.0, // 2% per bulan (per 30 hari)
            'late_grace_days' => 0,
        ]);

        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Pinjaman Modal',
            'total_amount' => 3000000,
            'tenor' => 3,
            'start_date' => '2026-09-01',
            'first_due_date' => '2026-10-01',
        ]);

        $inst1 = $plan->installments[0]; // due 2026-10-01, principal 1.000.000

        // Pay bill covering inst1 on 2026-11-05 (35 days late => ceil(35/30) = 2 months => 4% of 1.000.000 = 40.000)
        $billPay = $this->creditService->payCreditAccountBill($this->space, $this->user, $creditAccount, [
            'source_account_id' => $this->bankAccount->id,
            'amount' => 1000000,
            'payment_date' => '2026-11-05',
            'installment_ids' => [$inst1->id],
        ]);

        $this->assertEquals(40000, $billPay->late_interest_amount);
        $this->assertEquals(1040000, $billPay->total_amount);
        $this->assertEquals(8960000, $this->bankAccount->currentBalance());
        $this->assertEquals(2000000, $creditAccount->currentLiability());

        // Early payoff of remaining 2 installments (inst2 due 2026-11-01, inst3 due 2026-12-01) on 2026-11-15:
        // inst2 is 14 days late => 1 month => 2% of 1.000.000 = 20.000
        // inst3 is not yet due => 0
        $payoff = $this->creditService->payoffPlan($this->space, $this->user, $plan, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-11-15',
        ]);

        $this->assertEquals(20000, $payoff['late_interest_paid']);
        $this->assertEquals(2020000, $payoff['total_paid']);
        $this->assertEquals(6940000, $this->bankAccount->currentBalance());
        $this->assertEquals(0, $creditAccount->currentLiability());
    }

    public function test_recurring_expense_and_transfer_apply_late_interest_when_confirmed_after_due_date(): void
    {
        $expenseSchedule = $this->recurringService->createSchedule($this->space, $this->user, [
            'type' => 'expense',
            'name' => 'Tagihan Internet Bulanan',
            'category_id' => $this->expenseCategory->id,
            'source_account_id' => $this->bankAccount->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-10',
            'amount' => 300000,
            'late_interest_type' => 'daily',
            'late_interest_rate' => 1.0, // 1% per hari
            'late_grace_days' => 1,
        ]);

        // Confirm on 2026-11-14 (4 days late - 1 grace day = 3 chargeable days => 3% of 300.000 = 9.000)
        $expenseTx = $this->recurringService->confirmOccurrence($expenseSchedule, '2026-11-10', $this->user, [
            'transaction_date' => '2026-11-14',
        ]);

        $this->assertEquals(309000, $expenseTx->totalAmount());
        $this->assertEquals(9691000, $this->bankAccount->currentBalance());

        $occ = $expenseSchedule->occurrences()->where('status', 'confirmed')->firstOrFail();
        $this->assertEquals(9000, $occ->late_interest_amount);
        $this->assertEquals(309000, $occ->amount);

        // Transfer recurring with fixed_once late interest
        $transferSchedule = $this->recurringService->createSchedule($this->space, $this->user, [
            'type' => 'transfer',
            'name' => 'Setor Tabungan Wajib',
            'source_account_id' => $this->bankAccount->id,
            'destination_account_id' => $this->savingsAccount->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-05',
            'amount' => 500000,
            'late_interest_type' => 'fixed_once',
            'late_interest_rate' => 2.0, // 2% flat = 10.000
            'late_grace_days' => 0,
        ]);

        $transferTx = $this->recurringService->confirmOccurrence($transferSchedule, '2026-11-05', $this->user, [
            'transaction_date' => '2026-11-07',
        ]);

        $this->assertEquals(500000, $transferTx->totalAmount());
        $this->assertEquals(10000, (float) $transferTx->fee_amount);
        $this->assertEquals(510000, $transferTx->totalDeductedFromSource());
        $this->assertEquals(9181000, $this->bankAccount->currentBalance()); // 9,691,000 - 510,000
        $this->assertEquals(2500000, $this->savingsAccount->currentBalance()); // 2,000,000 + 500,000
    }

    public function test_recurring_credit_payment_inherits_credit_account_late_interest_rule(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Kartu Kredit Auto Bunga',
            'type' => 'credit_card',
            'credit_limit' => 8000000,
            'due_day' => 10,
            'late_interest_type' => 'fixed_once',
            'late_interest_rate' => 3.0,
            'late_grace_days' => 0,
        ]);

        $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja Rutin',
            'total_amount' => 1000000,
            'tenor' => 1,
            'start_date' => '2026-10-20',
            'first_due_date' => '2026-11-10',
        ]);

        $schedule = $this->recurringService->createSchedule($this->space, $this->user, [
            'type' => 'credit_payment',
            'name' => 'Bayar Kartu Kredit Auto Bunga',
            'credit_account_id' => $creditAccount->id,
            'source_account_id' => $this->bankAccount->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-10',
            'amount' => 1000000,
        ]);

        $this->assertSame('Bunga telat 3% flat sekali telat', $schedule->lateInterestRuleLabel());

        // Confirm 5 days after due date => 3% of 1.000.000 = 30.000
        $tx = $this->recurringService->confirmOccurrence($schedule, '2026-11-10', $this->user, [
            'transaction_date' => '2026-11-15',
        ]);

        $this->assertEquals(30000, (float) $tx->fee_amount);
        $this->assertEquals(1030000, $tx->totalDeductedFromSource());
        $this->assertEquals(8970000, $this->bankAccount->currentBalance());
        $this->assertEquals(0, $creditAccount->currentLiability());
    }

    public function test_credit_and_recurring_views_render_cleanly_with_late_interest_features(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Kartu Render Test',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
            'late_interest_type' => 'daily',
            'late_interest_rate' => 0.2,
            'late_grace_days' => 1,
        ]);

        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Laptop Render',
            'total_amount' => 1200000,
            'tenor' => 3,
            'start_date' => '2026-09-01',
            'first_due_date' => now()->subDays(5)->toDateString(),
        ]);

        $schedule = $this->recurringService->createSchedule($this->space, $this->user, [
            'type' => 'expense',
            'name' => 'Listrik Render',
            'category_id' => $this->expenseCategory->id,
            'source_account_id' => $this->bankAccount->id,
            'frequency' => 'monthly',
            'start_date' => now()->subDays(4)->toDateString(),
            'amount' => 250000,
            'late_interest_type' => 'monthly',
            'late_interest_rate' => 2.5,
            'late_grace_days' => 0,
        ]);

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.index'))
            ->assertOk()
            ->assertSee('Bunga telat 0,2% per hari');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.plans.show', $plan))
            ->assertOk()
            ->assertSee('+Telat');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.accounts.statement', $creditAccount))
            ->assertOk()
            ->assertSee('Bunga Keterlambatan Lembar Tagihan');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('recurring.index'))
            ->assertOk()
            ->assertSee('Bunga telat 2,5% per bulan');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('recurring.create'))
            ->assertOk()
            ->assertSee('Skema Bunga Telat');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('recurring.edit', $schedule))
            ->assertOk()
            ->assertSee('Skema Bunga Telat');

        $this->actingAs($this->user)->withSession(['active_space_id' => $this->space->id])
            ->get(route('recurring.show', $schedule))
            ->assertOk()
            ->assertSee('Aturan Bunga Keterlambatan')
            ->assertSee('Tambah Denda / Bunga Telat Manual');
    }

    public function test_credit_account_and_recurring_schedule_accept_fixed_amount_with_indonesian_formatting_and_validate_limits(): void
    {
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Kartu Kredit Denda Tetap',
                'type' => 'credit_card',
                'credit_limit' => '10.000.000',
                'billing_cycle_day' => 20,
                'due_day' => 5,
                'late_interest_type' => 'fixed_amount',
                'late_interest_rate' => '50.000',
                'late_grace_days' => 2,
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $creditAccount = CreditAccount::where('name', 'Kartu Kredit Denda Tetap')->firstOrFail();
        $this->assertSame('fixed_amount', $creditAccount->late_interest_type);
        $this->assertSame(50000.0, $creditAccount->late_interest_rate);
        $this->assertSame(2, $creditAccount->late_grace_days);
        $this->assertSame('Denda telat Rp 50.000 sekali telat (tenggang 2 hr)', $creditAccount->lateInterestRuleLabel());

        // Percentage scheme still enforces max 100%
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Kartu Tarif Terlalu Tinggi',
                'type' => 'credit_card',
                'credit_limit' => 5000000,
                'late_interest_type' => 'daily',
                'late_interest_rate' => '150',
                'late_grace_days' => 0,
            ])
            ->assertSessionHasErrors('late_interest_rate');

        $recurringResp = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('recurring.store'), [
                'type' => 'expense',
                'name' => 'IPL Kompleks Denda Tetap',
                'category_id' => $this->expenseCategory->id,
                'source_account_id' => $this->bankAccount->id,
                'frequency' => 'monthly',
                'start_date' => '2026-11-01',
                'amount' => 300000,
                'late_interest_type' => 'fixed_amount',
                'late_interest_rate' => '25.000',
                'late_grace_days' => 0,
            ]);

        $createdSchedule = RecurringSchedule::where('name', 'IPL Kompleks Denda Tetap')->firstOrFail();
        $recurringResp->assertRedirect(route('recurring.show', $createdSchedule));
        $this->assertSame('fixed_amount', $createdSchedule->late_interest_type);
        $this->assertSame(25000.0, $createdSchedule->late_interest_rate);
        $this->assertSame('Denda telat Rp 25.000 sekali telat', $createdSchedule->lateInterestRuleLabel());
    }

    public function test_fixed_amount_charges_once_per_overdue_statement_or_payoff_and_not_per_item(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'BCA Denda Rp',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
            'billing_cycle_day' => 20,
            'due_day' => 10,
            'late_interest_type' => 'fixed_amount',
            'late_interest_rate' => 50000,
            'late_grace_days' => 1,
        ]);

        $planA = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja 1',
            'total_amount' => 300000,
            'tenor' => 1,
            'start_date' => '2026-10-15',
            'first_due_date' => '2026-11-10',
        ]);

        $planB = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja 2',
            'total_amount' => 200000,
            'tenor' => 1,
            'start_date' => '2026-10-18',
            'first_due_date' => '2026-11-10',
        ]);

        $this->travelTo('2026-11-15');
        $statement = $creditAccount->getStatementBill('2026-11');
        $this->assertSame(50000.0, $statement['estimated_late_interest']);
        $this->travelBack();

        // Paying within grace period (1 day late) => Rp 0
        // Paying 5 days late on 2026-11-15 => charged ONCE (Rp 50.000, not Rp 100.000)
        $payment = $this->creditService->payCreditAccountBill($this->space, $this->user, $creditAccount, [
            'source_account_id' => $this->bankAccount->id,
            'amount' => 500000,
            'payment_date' => '2026-11-15',
            'installment_ids' => [
                $planA->installments[0]->id,
                $planB->installments[0]->id,
            ],
        ]);

        $this->assertSame(50000.0, (float) $payment->late_interest_amount);
        $this->assertSame(550000.0, (float) $payment->total_amount);
        $this->assertSame(9450000.0, (float) $this->bankAccount->currentBalance());
        $this->assertSame(0.0, (float) $creditAccount->currentLiability());

        // Early payoff covering multiple overdue installments also charges fixed_amount once
        $multiPlan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Cicilan Telat Ganda',
            'total_amount' => 1000000,
            'tenor' => 2,
            'start_date' => '2026-08-01',
            'first_due_date' => '2026-09-10',
        ]);

        $payoff = $this->creditService->payoffPlan($this->space, $this->user, $multiPlan, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-11-15',
        ]);

        $this->assertSame(50000.0, (float) $payoff['late_interest_paid']);
        $this->assertSame(1050000.0, (float) $payoff['total_paid']);
        $this->assertSame(8400000.0, (float) $this->bankAccount->currentBalance());
    }

    public function test_manual_late_fee_works_via_http_even_when_account_and_schedule_type_is_none(): void
    {
        $creditAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Kartu Tanpa Skema',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
            'late_interest_type' => 'none',
            'late_interest_rate' => 0,
            'late_grace_days' => 0,
        ]);

        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $creditAccount->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja Insidental',
            'total_amount' => 500000,
            'tenor' => 1,
            'start_date' => '2026-10-01',
            'first_due_date' => '2026-11-01',
        ]);

        $schedule = $this->recurringService->createSchedule($this->space, $this->user, [
            'type' => 'expense',
            'name' => 'Tagihan Air Manual',
            'category_id' => $this->expenseCategory->id,
            'source_account_id' => $this->bankAccount->id,
            'frequency' => 'monthly',
            'start_date' => '2026-11-01',
            'amount' => 100000,
            'late_interest_type' => 'none',
            'late_interest_rate' => 0,
            'late_grace_days' => 0,
        ]);

        // All payment views expose the manual late fee trigger and two-way total input even with type='none'
        foreach ([
            route('credit.index'),
            route('credit.accounts.statement', $creditAccount),
            route('credit.plans.show', $plan),
            route('recurring.index'),
            route('recurring.show', $schedule),
        ] as $url) {
            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->get($url)
                ->assertOk()
                ->assertSee('Tambah Denda / Bunga Telat Manual')
                ->assertSee('Total Dibayar / Keluar (Rp)');
        }

        // Submitting manual late fee on 'none' credit account
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.payBill', $creditAccount), [
                'source_account_id' => $this->bankAccount->id,
                'amount' => '500000',
                'late_interest_amount' => '35.000',
                'payment_date' => '2026-11-01',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $this->assertDatabaseHas('credit_payments', [
            'credit_account_id' => $creditAccount->id,
            'principal_amount' => 500000,
            'late_interest_amount' => 35000,
            'total_amount' => 535000,
        ]);
        $this->assertSame(9465000.0, (float) $this->bankAccount->currentBalance());

        // Submitting manual late fee on 'none' recurring schedule
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('recurring.confirm', $schedule), [
                'due_date' => '2026-11-01',
                'transaction_date' => '2026-11-01',
                'late_interest_amount' => '15.000',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('recurring_occurrences', [
            'recurring_schedule_id' => $schedule->id,
            'due_date' => '2026-11-01',
            'status' => 'confirmed',
            'late_interest_amount' => 15000,
            'amount' => 115000,
        ]);
        $this->assertSame(9350000.0, (float) $this->bankAccount->currentBalance());
    }
}
