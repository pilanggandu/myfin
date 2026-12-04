<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\Space;
use App\Models\User;
use App\Services\CashflowProjectionService;
use App\Services\DataCleanService;
use App\Services\GlobalSearchService;
use App\Services\NetWorthAnalysisService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReceivableTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $otherUser;

    private Space $space;

    private Space $otherSpace;

    private Account $bca;

    private Account $gopay;

    private Account $cash;

    private Category $foodExpense;

    private Category $salaryIncome;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Pemilik Utama',
            'email' => 'owner@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->space = Space::create([
            'name' => 'Ruang Pribadi',
            'type' => 'personal',
            'owner_id' => $this->user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->space->members()->attach($this->user->id, ['role' => 'owner', 'status' => 'active']);
        $this->space->createDefaultCategories();

        $this->otherUser = User::factory()->create([
            'name' => 'Pengguna Lain',
            'email' => 'other@example.com',
            'password' => Hash::make('secret123'),
        ]);

        $this->otherSpace = Space::create([
            'name' => 'Ruang Lain',
            'type' => 'personal',
            'owner_id' => $this->otherUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->otherSpace->members()->attach($this->otherUser->id, ['role' => 'owner', 'status' => 'active']);
        $this->otherSpace->createDefaultCategories();

        $this->bca = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Bank BCA',
            'type' => 'bank',
            'opening_balance' => 1000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->gopay = Account::create([
            'space_id' => $this->space->id,
            'name' => 'GoPay',
            'type' => 'e-wallet',
            'opening_balance' => 50000,
            'opened_on' => '2026-01-01',
        ]);

        $this->cash = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Dompet Tunai',
            'type' => 'cash',
            'opening_balance' => 20000,
            'opened_on' => '2026-01-01',
        ]);

        $this->foodExpense = Category::where('space_id', $this->space->id)
            ->where('type', 'expense')
            ->first()
            ?? Category::create([
                'space_id' => $this->space->id,
                'name' => 'Makanan & Minuman',
                'type' => 'expense',
            ]);

        $this->salaryIncome = Category::where('space_id', $this->space->id)
            ->where('type', 'income')
            ->first()
            ?? Category::create([
                'space_id' => $this->space->id,
                'name' => 'Pemasukan Lainnya',
                'type' => 'income',
            ]);
    }

    public function test_user_can_lend_and_receive_partial_and_full_repayments_across_different_accounts_without_distorting_income_expense_or_budget(): void
    {
        $now = $this->space->now();
        $lentDate = $now->toDateString();

        $budget = Budget::create([
            'space_id' => $this->space->id,
            'category_id' => $this->foodExpense->id,
            'year' => $now->year,
            'month' => $now->month,
            'limit_amount' => 500000,
        ]);

        // 1. Pinjamkan Rp 200.000 dari Bank BCA
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Budi',
                'title' => 'Pinjam Dana Darurat',
                'principal_amount' => '200.000',
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $lentDate,
                'lent_time' => '09:00',
                'due_date' => $now->copy()->addDays(10)->toDateString(),
                'request_key' => 'req-lend-cross-1',
            ]);

        $receivable = Receivable::firstOrFail();
        $response->assertRedirect(route('receivables.show', $receivable));

        $this->assertEquals(800000.0, $this->bca->fresh()->currentBalance());
        $this->assertEquals('unpaid', $receivable->status);
        $this->assertEquals(200000.0, $receivable->remainingAmount());

        // Pencairan piutang TIDAK dihitung sebagai Expense maupun memakan Budget
        $this->assertEquals(0.0, $budget->fresh()->spentAmount());
        $this->assertEquals(0.0, (float) FinancialTransaction::where('space_id', $this->space->id)->expense()->posted()->count());

        // 2. Cicilan ke-1: Budi transfer balik Rp 100.000 ke GoPay (rekening berbeda!)
        $repay1 = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => '100.000',
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $lentDate,
                'payment_time' => '14:00',
                'request_key' => 'req-repay-cross-1',
            ]);

        $repay1->assertRedirect(route('receivables.show', $receivable));
        $receivable->refresh();

        $this->assertEquals(150000.0, $this->gopay->fresh()->currentBalance());
        $this->assertEquals('partial', $receivable->status);
        $this->assertEquals(100000.0, $receivable->paid_amount);
        $this->assertEquals(100000.0, $receivable->remainingAmount());

        // Pelunasan pokok TIDAK dihitung sebagai Income
        $this->assertEquals(0, FinancialTransaction::where('space_id', $this->space->id)->income()->posted()->count());

        // 3. Cicilan ke-2 (Pelunasan): Budi kasih tunai Rp 100.000 ke Dompet Tunai
        $repay2 = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 100000,
                'destination_account_id' => $this->cash->id,
                'payment_date' => $lentDate,
                'payment_time' => '18:00',
                'request_key' => 'req-repay-cross-2',
            ]);

        $repay2->assertRedirect(route('receivables.show', $receivable));
        $receivable->refresh();

        $this->assertEquals(120000.0, $this->cash->fresh()->currentBalance());
        $this->assertEquals(800000.0, $this->bca->fresh()->currentBalance());
        $this->assertEquals('paid', $receivable->status);
        $this->assertEquals(0.0, $receivable->remainingAmount());
        $this->assertNotNull($receivable->settled_at);

        // Dashboard: monthlyIncome & monthlyExpense tetap Rp 0 (murni asset movement)
        $dashRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'));
        $dashRes->assertOk();
        $dashRes->assertViewHas('monthlyIncome', 0);
        $dashRes->assertViewHas('monthlyExpense', 0);

        // Report P&L tetap Rp 0, sedangkan mutasi harian kas mencerminkan 3 transaksi kas
        $reportRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('reports.index', ['year' => $now->year, 'month' => $now->month]));
        $reportRes->assertOk();
        $reportRes->assertViewHas('totalIncome', 0);
        $reportRes->assertViewHas('totalExpense', 0);

        $dailyCashflows = $reportRes->viewData('dailyCashflows');
        $todayLedger = collect($dailyCashflows)->firstWhere('date', $lentDate);
        $this->assertNotNull($todayLedger);
        $this->assertEquals(200000.0, (float) $todayLedger->inflow);
        $this->assertEquals(200000.0, (float) $todayLedger->outflow);
        $this->assertEquals(1070000.0, (float) $todayLedger->closing_balance);
    }

    public function test_split_bill_talangan_records_receivable_and_personal_expense_together(): void
    {
        $now = $this->space->now();
        $budget = Budget::create([
            'space_id' => $this->space->id,
            'category_id' => $this->foodExpense->id,
            'year' => $now->year,
            'month' => $now->month,
            'limit_amount' => 300000,
        ]);

        // Bayar bill restoran total 150.000 dari BCA: 100.000 talangan Rina + 50.000 porsi pribadi
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Rina',
                'title' => 'Makan Malam Bersama',
                'principal_amount' => 100000,
                'personal_expense_amount' => 50000,
                'expense_category_id' => $this->foodExpense->id,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
                'lent_time' => '20:00',
                'request_key' => 'req-split-bill-1',
            ]);

        $receivable = Receivable::firstOrFail();
        $response->assertRedirect(route('receivables.show', $receivable));

        // Total kas keluar BCA = 150.000 -> sisa 850.000
        $this->assertEquals(850000.0, $this->bca->fresh()->currentBalance());
        $this->assertEquals(100000.0, $receivable->remainingAmount());
        $this->assertEquals(50000.0, $receivable->personal_expense_amount);

        // Hanya porsi pribadi 50.000 yang masuk pos pengeluaran dan budget
        $this->assertNotNull($receivable->personalExpenseTransaction);
        $this->assertEquals('expense', $receivable->personalExpenseTransaction->type);
        $this->assertEquals(50000.0, $budget->fresh()->spentAmount());
    }

    public function test_repayment_with_interest_records_extra_as_income_and_validates_principal_ceiling(): void
    {
        $now = $this->space->now();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Andi',
                'title' => 'Talangan Tiket Konser',
                'principal_amount' => 100000,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
            ]);

        $receivable = Receivable::firstOrFail();

        // Gagal jika pokok lebih besar dari sisa piutang
        $invalidRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 120000,
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $now->toDateString(),
            ]);
        $invalidRes->assertSessionHasErrors('principal_amount');

        // Berhasil bayar pokok 100.000 + lebih/tip 15.000 masuk ke GoPay
        $validRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 100000,
                'interest_amount' => 15000,
                'interest_category_id' => $this->salaryIncome->id,
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $now->toDateString(),
            ]);
        $validRes->assertRedirect(route('receivables.show', $receivable));

        $receivable->refresh();
        $this->assertEquals('paid', $receivable->status);
        $this->assertEquals(165000.0, $this->gopay->fresh()->currentBalance());
    }

    public function test_gopay_receives_exact_principal_plus_interest_and_income_transaction_only_covers_interest(): void
    {
        $now = $this->space->now();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Andi',
                'title' => 'Pinjam Uang',
                'principal_amount' => 100000,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
            ]);

        $receivable = Receivable::firstOrFail();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 100000,
                'interest_amount' => 15000,
                'interest_category_id' => $this->salaryIncome->id,
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $now->toDateString(),
            ]);

        $this->assertEquals(165000.0, $this->gopay->fresh()->currentBalance());

        $payment = ReceivablePayment::firstOrFail();
        $this->assertNotNull($payment->transaction);
        $this->assertEquals('receivable_repayment', $payment->transaction->type);
        $this->assertEquals(100000.0, $payment->transaction->totalAmount());

        $this->assertNotNull($payment->interestTransaction);
        $this->assertEquals('income', $payment->interestTransaction->type);
        $this->assertEquals(15000.0, $payment->interestTransaction->totalAmount());
    }

    public function test_write_off_closes_receivable_without_double_cash_deduction_and_lowers_net_worth(): void
    {
        $now = $this->space->now();
        $netWorthService = app(NetWorthAnalysisService::class);

        $beforeSheet = $netWorthService->getCurrentBalanceSheet($this->space);
        $this->assertEquals(1070000.0, $beforeSheet['net_worth']);

        // Pinjam 200.000 dari BCA -> BCA jadi 800k, piutang jadi 200k => Net Worth tetap 1.070.000!
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Dodi',
                'title' => 'Pinjaman Usaha',
                'principal_amount' => 200000,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
            ]);

        $receivable = Receivable::firstOrFail();

        $afterLendSheet = $netWorthService->getCurrentBalanceSheet($this->space);
        $this->assertEquals(200000.0, $afterLendSheet['receivable_assets']);
        $this->assertEquals(1070000.0, $afterLendSheet['net_worth']);

        $trendAfterLend = $netWorthService->getHistoricalNetWorthTrend($this->space, 3, 'month', $now->year, $now->month);
        $lastTrendMonth = collect($trendAfterLend['trend'])->last();
        $this->assertEquals(200000.0, $lastTrendMonth['receivable_assets']);
        $this->assertEquals(1070000.0, $lastTrendMonth['net_worth']);

        // Ikhlaskan seluruhnya
        $woRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.write-off', $receivable), [
                'amount' => 200000,
                'write_off_date' => $now->toDateString(),
                'notes' => 'Diikhlaskan saja',
            ]);
        $woRes->assertRedirect(route('receivables.show', $receivable));

        $receivable->refresh();
        $this->assertEquals('written_off', $receivable->status);
        $this->assertEquals(0.0, $receivable->remainingAmount());

        // Saldo BCA TIDAK terpotong dua kali (tetap 800k), tetapi Net Worth turun Rp 200k menjadi 870k
        $this->assertEquals(800000.0, $this->bca->fresh()->currentBalance());

        $afterWriteOffSheet = $netWorthService->getCurrentBalanceSheet($this->space);
        $this->assertEquals(0.0, $afterWriteOffSheet['receivable_assets']);
        $this->assertEquals(870000.0, $afterWriteOffSheet['net_worth']);
    }

    public function test_historical_receivable_does_not_mutate_account_balance_and_can_edit_principal(): void
    {
        $now = $this->space->now();

        $res = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Siti',
                'title' => 'Piutang Tahun Lalu',
                'principal_amount' => 250000,
                'deduct_from_account' => '0',
                'lent_date' => $now->copy()->subMonths(2)->toDateString(),
            ]);

        $receivable = Receivable::firstOrFail();
        $res->assertRedirect(route('receivables.show', $receivable));

        $this->assertNull($receivable->disbursement_transaction_id);
        $this->assertEquals(1000000.0, $this->bca->fresh()->currentBalance());

        // Update pokok piutang historis
        $updRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('receivables.update', $receivable), [
                'borrower_name' => 'Siti Aminah',
                'title' => 'Piutang Lama Revisi',
                'principal_amount' => 300000,
                'lent_date' => $now->copy()->subMonths(2)->toDateString(),
            ]);
        $updRes->assertRedirect(route('receivables.show', $receivable));
        $this->assertEquals(300000.0, (float) $receivable->fresh()->principal_amount);
    }

    public function test_two_way_void_and_cancel_synchronization_between_receivables_and_transactions(): void
    {
        $now = $this->space->now();

        // 1. Buat piutang + 1 pelunasan ke GoPay
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Tono',
                'title' => 'Pinjaman Motor',
                'principal_amount' => 300000,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
            ]);

        $receivable = Receivable::firstOrFail();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 150000,
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $now->toDateString(),
            ]);

        $payment = ReceivablePayment::firstOrFail();
        $this->assertEquals(200000.0, $this->gopay->fresh()->currentBalance());
        $this->assertEquals(150000.0, $receivable->fresh()->remainingAmount());

        // Coba batalkan disbursement saat masih ada payment aktif -> harus ditolak!
        $voidDisbFail = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.void', $receivable->disbursementTransaction));
        $voidDisbFail->assertSessionHasErrors();
        $this->assertFalse($receivable->disbursementTransaction->fresh()->isVoid());

        // Halaman edit transaksi piutang diarahkan balik (guard)
        $editGuard = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.edit', $receivable->disbursementTransaction));
        $editGuard->assertRedirect();
        $editGuard->assertSessionHas('error');

        // 2. Void transaksi repayment DARI HALAMAN TRANSAKSI -> Payment piutang harus ikut void & sisa kembali 300k!
        $voidRepayRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.void', $payment->transaction));
        $voidRepayRes->assertRedirect();

        $this->assertTrue($payment->fresh()->isVoid());
        $this->assertTrue($payment->transaction->fresh()->isVoid());
        $this->assertEquals(50000.0, $this->gopay->fresh()->currentBalance());
        $this->assertEquals('unpaid', $receivable->fresh()->status);
        $this->assertEquals(300000.0, $receivable->fresh()->remainingAmount());

        // 3. Setelah tidak ada pembayaran aktif, cancel piutang mengembalikan saldo BCA dan void disbursement
        $cancelRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.cancel', $receivable));
        $cancelRes->assertRedirect(route('receivables.show', $receivable));

        $this->assertEquals('cancelled', $receivable->fresh()->status);
        $this->assertTrue($receivable->disbursementTransaction->fresh()->isVoid());
        $this->assertEquals(1000000.0, $this->bca->fresh()->currentBalance());

        // 4. Delete permanent hanya tersedia setelah cancelled
        $delRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->delete(route('receivables.destroy', $receivable));
        $delRes->assertRedirect(route('receivables.index'));
        $this->assertDatabaseMissing('receivables', ['id' => $receivable->id]);
    }

    public function test_projection_global_search_data_clean_and_space_isolation(): void
    {
        $now = $this->space->now();
        $dueDate = $now->copy()->addDays(5)->toDateString();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('receivables.store'), [
                'borrower_name' => 'Farah Talangan',
                'title' => 'Beli Tiket Pesawat',
                'principal_amount' => 450000,
                'deduct_from_account' => '1',
                'source_account_id' => $this->bca->id,
                'lent_date' => $now->toDateString(),
                'due_date' => $dueDate,
            ]);

        $receivable = Receivable::firstOrFail();

        // 1. Cashflow Projection menyertakan piutang bertempo
        $projectionService = app(CashflowProjectionService::class);
        $projWith = $projectionService->project($this->space, [
            'horizon_days' => 30,
            'include_receivables' => true,
        ]);
        $this->assertEquals(450000.0, $projWith['breakdown']['receivables']);
        $this->assertTrue(collect($projWith['timeline_events'])->contains(fn (array $e): bool => ($e['source_type'] ?? null) === 'receivable'));

        $projWithout = $projectionService->project($this->space, [
            'horizon_days' => 30,
            'include_receivables' => false,
        ]);
        $this->assertEquals(0.0, $projWithout['breakdown']['receivables']);

        // 2. Global Search menemukan piutang dan transaksi piutang
        $searchService = app(GlobalSearchService::class);
        $searchRes = $searchService->search($this->space, $this->user, [
            'q' => 'Farah',
            'scope' => 'all',
        ]);
        $this->assertNotEmpty($searchRes['groups']['receivables']);
        $this->assertSame('Farah Talangan', $searchRes['groups']['receivables'][0]['borrower_name']);

        // 3. Space Isolation: User B (Ruang Lain) mendapat 403 untuk semua aksi pada piutang Space A
        $this->actingAs($this->otherUser)
            ->withSession(['active_space_id' => $this->otherSpace->id])
            ->get(route('receivables.show', $receivable))
            ->assertForbidden();

        $this->actingAs($this->otherUser)
            ->withSession(['active_space_id' => $this->otherSpace->id])
            ->post(route('receivables.repay', $receivable), [
                'principal_amount' => 50000,
                'destination_account_id' => $this->gopay->id,
                'payment_date' => $now->toDateString(),
            ])
            ->assertForbidden();

        // 4. Data Clean menghapus piutang tanpa error FK
        $cleanService = app(DataCleanService::class);
        $cleanSummary = $cleanService->cleanSpace($this->space, ['receivables' => true]);
        $this->assertSame(1, $cleanSummary['receivables']);
        $this->assertDatabaseCount('receivables', 0);
    }

    public function test_receivables_views_render_cleanly_for_index_create_show_and_edit(): void
    {
        Carbon::setTestNow('2026-06-15 10:00:00');
        try {
            $member = Member::create([
                'space_id' => $this->space->id,
                'name' => 'Tim Kantor',
                'is_active' => true,
            ]);

            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->get(route('receivables.index'))
                ->assertOk()
                ->assertSee('Piutang & Talangan');

            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->get(route('receivables.create'))
                ->assertOk()
                ->assertSee('Catat Piutang & Talangan Baru');

            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->post(route('receivables.store'), [
                    'member_id' => $member->id,
                    'borrower_name' => 'Tim Kantor',
                    'title' => 'Talangan Catering',
                    'principal_amount' => 125000,
                    'deduct_from_account' => '1',
                    'source_account_id' => $this->bca->id,
                    'lent_date' => '2026-06-15',
                ]);

            $receivable = Receivable::firstOrFail();

            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->get(route('receivables.show', $receivable))
                ->assertOk()
                ->assertSee('Talangan Catering');

            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->get(route('receivables.edit', $receivable))
                ->assertOk()
                ->assertSee('Ubah Detail Piutang');
        } finally {
            Carbon::setTestNow();
        }
    }
}
