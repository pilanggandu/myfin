<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditDebitNote;
use App\Models\CreditFacility;
use App\Models\CreditPayment;
use App\Models\FinancialTransaction;
use App\Models\InstallmentPlan;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use App\Services\NetWorthAnalysisService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditAccuracyAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Space $space;

    protected Account $bankAccount;

    protected Category $expenseCategory;

    protected CreditAccount $creditCard;

    protected CreditService $creditService;

    protected TransactionService $transactionService;

    protected NetWorthAnalysisService $netWorthService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->space = Space::create([
            'name' => 'Ruang Audit Kredit',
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
            'name' => 'Bank BCA Utama',
            'type' => 'bank',
            'opening_balance' => 10000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->expenseCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Belanja & Tagihan',
            'type' => 'expense',
        ]);

        $this->creditService = app(CreditService::class);
        $this->transactionService = app(TransactionService::class);
        $this->netWorthService = app(NetWorthAnalysisService::class);

        $this->creditCard = $this->creditService->createCreditAccount($this->space, [
            'name' => 'BCA Visa Signature',
            'type' => 'credit_card',
            'credit_limit' => 5000000,
            'billing_cycle_day' => 20,
            'due_day' => 5,
        ]);
    }

    public function test_pay_installment_deducts_principal_plus_interest_and_admin_fee_from_bank_without_corrupting_non_installment_debt(): void
    {
        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Cicilan Laptop Berbunga',
            'total_amount' => 1200000,
            'tenor' => 3,
            'interest_rate' => 2.0,
            'admin_fee' => 15000,
            'start_date' => '2026-10-10',
            'first_due_date' => '2026-11-05',
        ]);

        // Tambah transaksi gesek biasa (non-cicilan) Rp 100.000
        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->creditCard->account_id,
            'category_id' => $this->expenseCategory->id,
            'amount' => 100000,
            'transaction_date' => '2026-10-12',
            'description' => 'Beli Kopi Non-Cicilan',
        ]);

        $this->creditCard->refresh();
        $this->assertEquals(1300000, $this->creditCard->currentLiability());
        $this->assertEquals(100000, $this->creditCard->nonInstallmentLiability());
        $this->assertEquals(3700000, $this->creditCard->availableLimit());

        $inst1 = $plan->installments()->where('installment_number', 1)->firstOrFail();
        $payment = $this->creditService->payInstallment($this->space, $this->user, $inst1, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-11-05',
        ]);

        // Pokok 400.000 + bunga 24.000 + admin 5.000 = 429.000 keluar penuh dari bank
        $this->assertEquals(400000, $payment->principal_amount);
        $this->assertEquals(24000, $payment->interest_amount);
        $this->assertEquals(5000, $payment->fee_amount);
        $this->assertEquals(429000, $payment->total_amount);
        $this->assertEquals(10000000 - 429000, $this->bankAccount->currentBalance());

        $tx = FinancialTransaction::findOrFail($payment->transaction_id);
        $this->assertEquals(29000, (float) $tx->fee_amount);
        $this->assertEquals(400000, $tx->totalAmount());
        $this->assertEquals(429000, $tx->totalDeductedFromSource());

        // Hutang non-cicilan Rp 100.000 tetap utuh, tidak termakan bunga/admin Rp 29.000
        $this->creditCard->refresh();
        $this->assertEquals(900000, $this->creditCard->currentLiability());
        $this->assertEquals(800000, $this->creditCard->installmentPrincipalLiability());
        $this->assertEquals(100000, $this->creditCard->nonInstallmentLiability());
        $this->assertEquals(4100000, $this->creditCard->availableLimit());
    }

    public function test_pay_credit_account_bill_with_statement_installment_ids_including_interest_and_fee(): void
    {
        $currentMonth = now()->format('Y-m');
        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Pembelian Tagihan Dengan Bunga',
            'total_amount' => 1000000,
            'tenor' => 1,
            'interest_rate' => 2.5,
            'admin_fee' => 5000,
            'start_date' => now()->toDateString(),
            'first_due_date' => now()->toDateString(),
        ]);

        $statement = $this->creditCard->getStatementBill($currentMonth);
        $this->assertEquals(1030000, $statement['total_pending']);
        $this->assertEquals(1000000, $this->creditCard->currentLiability());
        $this->assertEquals(1030000, $this->creditCard->totalPayableLiability());

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.payBill', $this->creditCard), [
                'source_account_id' => $this->bankAccount->id,
                'amount' => $statement['total_pending'],
                'payment_date' => now()->toDateString(),
                'installment_ids' => $statement['installments']->where('status', 'pending')->pluck('id')->all(),
                'redirect_to' => 'statement',
                'month' => $currentMonth,
            ]);

        $response->assertRedirect(route('credit.accounts.statement', [
            'creditAccount' => $this->creditCard,
            'month' => $currentMonth,
        ]));
        $response->assertSessionHasNoErrors();

        $this->assertEquals(10000000 - 1030000, $this->bankAccount->currentBalance());
        $this->creditCard->refresh();
        $this->assertEquals(0, $this->creditCard->currentLiability());
        $this->assertEquals(5000000, $this->creditCard->availableLimit());
        $this->assertSame(0, CreditDebitNote::where('credit_account_id', $this->creditCard->id)->count());
        $this->assertTrue($plan->fresh()->isCompleted());
    }

    public function test_pay_credit_account_bill_auto_allocate_handles_interest_fee_and_non_installment_debt(): void
    {
        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja Auto Alokasi',
            'total_amount' => 400000,
            'tenor' => 1,
            'interest_rate' => 6.0, // 24.000
            'admin_fee' => 5000,
            'start_date' => '2026-10-10',
            'first_due_date' => '2026-11-05',
        ]);

        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->creditCard->account_id,
            'category_id' => $this->expenseCategory->id,
            'amount' => 100000,
            'transaction_date' => '2026-10-12',
            'description' => 'Tagihan Non-Cicilan',
        ]);

        $this->creditCard->refresh();
        $this->assertEquals(500000, $this->creditCard->currentLiability());
        $this->assertEquals(529000, $this->creditCard->totalPayableLiability());

        $payment = $this->creditService->payCreditAccountBill($this->space, $this->user, $this->creditCard, [
            'source_account_id' => $this->bankAccount->id,
            'amount' => 529000,
            'payment_date' => '2026-11-05',
        ]);

        $this->assertEquals(500000, $payment->principal_amount);
        $this->assertEquals(24000, $payment->interest_amount);
        $this->assertEquals(5000, $payment->fee_amount);
        $this->assertEquals(529000, $payment->total_amount);
        $this->assertEquals(10000000 - 529000, $this->bankAccount->currentBalance());

        $this->creditCard->refresh();
        $this->assertEquals(0, $this->creditCard->currentLiability());
        $this->assertEquals(0, $this->creditCard->nonInstallmentLiability());
        $this->assertEquals(5000000, $this->creditCard->availableLimit());
        $this->assertTrue($plan->fresh()->isCompleted());
    }

    public function test_historical_net_worth_trend_does_not_double_count_credit_card_installments_or_cancelled_plans(): void
    {
        $activePlan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Cicilan Laptop Aktif',
            'total_amount' => 3000000,
            'tenor' => 3,
            'start_date' => '2026-05-05',
            'first_due_date' => '2026-06-05',
        ]);

        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->creditCard->account_id,
            'category_id' => $this->expenseCategory->id,
            'amount' => 500000,
            'transaction_date' => '2026-05-06',
            'description' => 'Gesek Tunai Non-Cicilan',
        ]);

        $cancelledPlan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Pembelian Dibatalkan',
            'total_amount' => 1000000,
            'tenor' => 1,
            'start_date' => '2026-05-07',
            'first_due_date' => '2026-06-05',
        ]);
        $this->creditService->voidCreditPurchase($this->space, $this->user, $cancelledPlan);

        $inst1 = $activePlan->installments()->where('installment_number', 1)->firstOrFail();
        $this->creditService->payInstallment($this->space, $this->user, $inst1, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-06-05',
        ]);

        $trend = $this->netWorthService->getHistoricalNetWorthTrend($this->space, 3, 'month', 2026, 6);
        $mayRow = collect($trend['trend'])->firstWhere('key', '2026-05');
        $juneRow = collect($trend['trend'])->firstWhere('key', '2026-06');

        // Mei: bank 10M, hutang = 3M cicilan + 500k non-cicilan = 3.5M (bukan 6.5M!) -> NW 6.5M
        $this->assertNotNull($mayRow);
        $this->assertEquals(500000, $mayRow['credit_debt']);
        $this->assertEquals(3000000, $mayRow['installment_debt']);
        $this->assertEquals(3500000, $mayRow['liabilities']);
        $this->assertEquals(6500000, $mayRow['net_worth']);

        // Juni: bank 9M, hutang = 2M cicilan + 500k non-cicilan = 2.5M -> NW tetap 6.5M
        $this->assertNotNull($juneRow);
        $this->assertEquals(9000000, $juneRow['assets']);
        $this->assertEquals(500000, $juneRow['credit_debt']);
        $this->assertEquals(2000000, $juneRow['installment_debt']);
        $this->assertEquals(2500000, $juneRow['liabilities']);
        $this->assertEquals(6500000, $juneRow['net_worth']);
    }

    public function test_over_limit_card_does_not_reduce_other_cards_available_limit_and_facility_temp_limit_works(): void
    {
        // Card A (from setUp) punya limit 5M + temp 2M -> beli 6.5M -> lalu temp expired (over-limit 1.5M)
        $this->creditCard->update([
            'temporary_limit' => 2000000,
            'temporary_limit_expires_at' => now()->addDays(5)->toDateString(),
        ]);

        $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Pembelian Temporer',
            'total_amount' => 6500000,
            'tenor' => 1,
            'start_date' => '2026-11-01',
        ]);

        // Simulasikan temporary limit berakhir -> hutang 6.5M melebihi limit permanen 5M
        $this->creditCard->update([
            'temporary_limit_expires_at' => now()->subDay()->toDateString(),
        ]);

        $cardB = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Kartu Mandiri Lain',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
        ]);

        $facility = $this->creditService->createCreditFacility($this->space, [
            'name' => 'Mandiri Shared Pool',
            'total_limit' => 20000000,
        ]);
        $cardC = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Mandiri Titanium',
            'type' => 'credit_card',
            'credit_facility_id' => $facility->id,
            'temporary_limit' => 5000000,
            'temporary_limit_expires_at' => now()->addDays(10)->toDateString(),
        ]);

        $this->assertEquals(0, $this->creditCard->fresh()->availableLimit());
        $this->assertEquals(10000000, $cardB->availableLimit());
        $this->assertEquals(25000000, $cardC->effectiveLimit());
        $this->assertEquals(25000000, $cardC->availableLimit());

        // Space available = Card A (0) + Card B (10M) + Facility (25M) = 35M (over-limit Card A -1.5M tidak memotong Card B!)
        $this->assertEquals(40000000, $this->space->totalCreditLimit());
        $this->assertEquals(6500000, $this->space->creditLiabilities());
        $this->assertEquals(35000000, $this->space->totalAvailableLimit());
    }

    public function test_paylater_and_loan_account_limits_and_positive_overpayment_do_not_show_fake_debt(): void
    {
        $paylater = $this->creditService->createCreditAccount($this->space, [
            'name' => 'GoPayLater Limit',
            'type' => 'paylater',
            'credit_limit' => 3000000,
        ]);

        $loanOverpaid = Account::create([
            'space_id' => $this->space->id,
            'name' => 'KTA Kelebihan Bayar',
            'type' => 'loan',
            'opening_balance' => 150000, // kelebihan bayar / refund positif
            'opened_on' => '2026-01-01',
        ]);

        $paylaterLedger = $paylater->ledgerAccount->fresh('creditAccount');
        $this->assertEquals(3000000, $paylaterLedger->availableLimit());
        $this->assertEquals(0, $paylaterLedger->liabilityAmount());

        // Saldo positif pada rekening pinjaman tidak boleh berubah jadi kewajiban palsu
        $this->assertEquals(0, $loanOverpaid->liabilityAmount());

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('accounts.index', ['group' => 'type']));

        $response->assertOk();
        $response->assertSee('GoPayLater Limit');
        $response->assertSee('3.000.000');

        $groups = $response->viewData('accountGroups');
        $paylaterGroup = $groups->firstWhere('type', 'paylater');
        $loanGroup = $groups->firstWhere('type', 'loan');

        $this->assertSame('Total Sisa Limit', $paylaterGroup['summary_label']);
        $this->assertEquals(3000000, $paylaterGroup['total_amount']);

        $this->assertSame('Total Kewajiban', $loanGroup['summary_label']);
        $this->assertEquals(0, $loanGroup['total_amount']);
    }

    public function test_indonesian_formatted_credit_limits_and_voiding_credit_payment_cleans_up_payments_and_notes(): void
    {
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.facilities.store'), [
                'name' => 'Pool Format Indonesia',
                'total_limit' => '25.500.000,50',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $facility = CreditFacility::where('name', 'Pool Format Indonesia')->firstOrFail();
        $this->assertEquals(25500000.50, $facility->total_limit);

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Kartu Limit Ribuan Titik',
                'type' => 'credit_card',
                'credit_limit' => '15.000.000',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $card = CreditAccount::where('name', 'Kartu Limit Ribuan Titik')->firstOrFail();
        $this->assertEquals(15000000, $card->credit_limit);

        // Uji void transaksi pembayaran cicilan yang sempat membuat Nota Kredit selisih pembulatan
        $plan = $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $card->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'HP Pembulatan',
            'total_amount' => 1802000,
            'tenor' => 12,
            'start_date' => '2026-11-01',
        ]);

        $inst1 = $plan->installments()->where('installment_number', 1)->firstOrFail();
        $this->assertEquals(150174, $inst1->principal_amount);

        $payment = $this->creditService->payInstallment($this->space, $this->user, $inst1, [
            'source_account_id' => $this->bankAccount->id,
            'amount' => 150166,
            'payment_date' => '2026-11-04',
        ]);

        $this->assertEquals(1, CreditPayment::where('transaction_id', $payment->transaction_id)->count());
        $this->assertEquals(1, CreditDebitNote::where('installment_id', $inst1->id)->count());

        $tx = FinancialTransaction::findOrFail($payment->transaction_id);
        $this->transactionService->voidTransaction($tx, $this->user, 'Batal bayar untuk audit');

        // CreditPayment & Nota Kredit pembulatan harus bersih dan pokok cicilan kembali ke 150.174
        $this->assertEquals(0, CreditPayment::where('transaction_id', $tx->id)->count());
        $this->assertEquals(0, CreditDebitNote::where('installment_id', $inst1->id)->count());

        $inst1->refresh();
        $this->assertTrue($inst1->isPending());
        $this->assertEquals(150174, $inst1->principal_amount);
        $this->assertEquals(1802000, $plan->fresh()->total_amount);
        $this->assertEquals(1802000, $card->fresh()->currentLiability());
        $this->assertEquals(10000000, $this->bankAccount->fresh()->currentBalance());
    }

    public function test_loan_account_requires_no_limit_allows_installments_and_does_not_inflate_revolving_limit_or_utilization(): void
    {
        // Kartu kredit (from setUp) punya limit 5jt -> belanja 1jt (utilisasi kartu 20%)
        $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Belanja Kartu Kredit',
            'total_amount' => 1000000,
            'tenor' => 2,
            'start_date' => '2026-11-01',
        ]);

        // 1. Buat akun Pinjaman (loan) via HTTP TANPA field credit_limit
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'KTA Mandiri',
                'type' => 'loan',
                'due_day' => 10,
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $loanAccount = CreditAccount::where('name', 'KTA Mandiri')->firstOrFail();
        $this->assertTrue($loanAccount->isLoan());
        $this->assertEquals(0, $loanAccount->credit_limit);
        $this->assertEquals(0, $loanAccount->effectiveLimit());
        $this->assertEquals(0, $loanAccount->availableLimit());
        $this->assertNull($loanAccount->ledgerAccount->availableLimit());

        // 2. Catat cicilan pinjaman Rp 12.000.000 via HTTP meskipun credit_limit = 0
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.purchases.store'), [
                'credit_account_id' => $loanAccount->id,
                'category_id' => $this->expenseCategory->id,
                'name' => 'Pencairan KTA',
                'total_amount' => '12.000.000',
                'tenor' => 4,
                'start_date' => '2026-11-01',
            ])
            ->assertRedirect();

        $loanPlan = InstallmentPlan::where('credit_account_id', $loanAccount->id)->firstOrFail();
        $inst1 = $loanPlan->installments()->where('installment_number', 1)->firstOrFail();

        // Bayar 1 cicilan 3jt -> sisa hutang 9jt, progres lunas 25%, limit tersedia tetap 0 (bukan 3jt!)
        $this->creditService->payInstallment($this->space, $this->user, $inst1, [
            'source_account_id' => $this->bankAccount->id,
            'payment_date' => '2026-12-01',
        ]);

        $loanAccount->refresh();
        $this->assertEquals(9000000, $loanAccount->currentLiability());
        $this->assertEquals(0, $loanAccount->availableLimit());
        $loanSummary = $loanAccount->loanProgressSummary();
        $this->assertEquals(12000000, $loanSummary['total_borrowed']);
        $this->assertEquals(3000000, $loanSummary['paid_principal']);
        $this->assertEquals(25.0, $loanSummary['progress_percentage']);

        // 3. Metrik Space & NetWorth: Total Limit = 5jt, Limit Tersedia = 4jt, Utilisasi Kartu = 20% (bukan 200%!), Total Kewajiban = 10jt
        $this->assertEquals(5000000, $this->space->totalCreditLimit());
        $this->assertEquals(4000000, $this->space->totalAvailableLimit());
        $this->assertEquals(1000000, $this->space->revolvingCreditLiabilities());
        $this->assertEquals(9000000, $this->space->loanLiabilities());
        $this->assertEquals(10000000, $this->space->creditLiabilities());

        $balanceSheet = $this->netWorthService->getCurrentBalanceSheet($this->space);
        $this->assertEquals(5000000, $balanceSheet['total_credit_limit']);
        $this->assertEquals(20.0, $balanceSheet['credit_utilization']);
        $this->assertEquals(10000000, $balanceSheet['total_liabilities']);

        // 4. Halaman /credit & /credit/purchases/create & statement merender label pinjaman tanpa limit palsu
        $creditIndex = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.index'));
        $creditIndex->assertOk();
        $creditIndex->assertSee('25% Lunas', false);
        $creditIndex->assertSee('Termasuk pinjaman Rp 9.000.000', false);
        $this->assertEquals(20.0, $creditIndex->viewData('totalUtilizationRate'));

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.accounts.statement', $loanAccount))
            ->assertOk()
            ->assertSee('Pinjaman tanpa limit', false);

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.purchases.create'))
            ->assertOk()
            ->assertSee('Pinjaman • Sisa Hutang', false);
    }
}
