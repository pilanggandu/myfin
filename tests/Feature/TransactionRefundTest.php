<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Space;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransactionRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $userA;

    private User $userB;

    private Space $spaceA;

    private Space $spaceB;

    private Account $bca;

    private Account $gopay;

    private Category $incomeCat;

    private Category $expenseCat;

    private Category $shoppingCat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userA = User::factory()->create(['name' => 'User A', 'email' => 'refund.a@example.com']);
        $this->spaceA = Space::create([
            'name' => 'Ruang Personal A',
            'type' => 'personal',
            'owner_id' => $this->userA->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->spaceA->members()->attach($this->userA->id, ['role' => 'owner', 'status' => 'active']);

        $this->userB = User::factory()->create(['name' => 'User B', 'email' => 'refund.b@example.com']);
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
            'opening_balance' => 0,
            'opened_on' => '2026-01-01',
        ]);

        $this->incomeCat = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Gaji',
            'type' => 'income',
        ]);

        $this->expenseCat = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Makan',
            'type' => 'expense',
        ]);

        $this->shoppingCat = Category::create([
            'space_id' => $this->spaceA->id,
            'name' => 'Belanja',
            'type' => 'expense',
        ]);
    }

    public function test_user_can_record_partial_and_full_expense_refund_via_http(): void
    {
        $txService = app(TransactionService::class);
        $expense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->shoppingCat->id,
            'amount' => 500000,
            'transaction_date' => '2026-12-01',
            'description' => 'Beli Sepatu',
        ]);

        $this->assertEquals(9500000, $this->bca->currentBalance());

        // Partial refund Rp 200.000 ke GoPay
        $response1 = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('transactions.refund', $expense), [
                'amount' => '200.000',
                'account_id' => $this->gopay->id,
                'transaction_date' => '2026-12-03',
                'description' => 'Refund Ongkir & Voucher',
                'notes' => 'Cashback retur sebagian',
            ]);

        $response1->assertRedirect(route('transactions.show', $expense));
        $response1->assertSessionHas('success');

        $this->assertEquals(9500000, $this->bca->currentBalance());
        $this->assertEquals(200000, $this->gopay->currentBalance());

        $expense->refresh();
        $this->assertEquals(200000, $expense->refundedAmount());
        $this->assertEquals(300000, $expense->remainingRefundableAmount());
        $this->assertTrue($expense->canBeRefunded());

        // Sisa refund Rp 300.000 ke BCA
        $response2 = $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->post(route('transactions.refund', $expense), [
                'amount' => '300.000',
                'account_id' => $this->bca->id,
                'transaction_date' => '2026-12-04',
            ]);

        $response2->assertRedirect(route('transactions.show', $expense));

        $this->assertEquals(9800000, $this->bca->currentBalance());
        $this->assertEquals(200000, $this->gopay->currentBalance());

        $expense->refresh();
        $this->assertEquals(500000, $expense->refundedAmount());
        $this->assertEquals(0, $expense->remainingRefundableAmount());
        $this->assertFalse($expense->canBeRefunded());

        $refundTx = FinancialTransaction::where('refunded_transaction_id', $expense->id)->latest('id')->first();
        $this->assertNotNull($refundTx);
        $this->assertEquals('refund', $refundTx->type);
        $this->assertEquals('Refund: Beli Sepatu', $refundTx->description);
        $this->assertTrue($refundTx->isExpenseRefund());
    }

    public function test_cannot_refund_more_than_remaining_refundable_amount(): void
    {
        $txService = app(TransactionService::class);
        $expense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->shoppingCat->id,
            'amount' => 300000,
            'transaction_date' => '2026-12-01',
            'description' => 'Jaket',
        ]);

        $txService->refundTransaction($expense, $this->userA, [
            'amount' => 200000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-02',
        ]);

        $this->expectException(ValidationException::class);

        $txService->refundTransaction($expense, $this->userA, [
            'amount' => 150000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-03',
        ]);
    }

    public function test_income_refund_deducts_balance_and_reduces_income(): void
    {
        $txService = app(TransactionService::class);
        $income = $txService->recordIncome($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->incomeCat->id,
            'amount' => 1000000,
            'transaction_date' => '2026-12-01',
            'description' => 'Pembayaran Proyek',
        ]);

        $this->assertEquals(11000000, $this->bca->currentBalance());

        $refund = $txService->refundTransaction($income, $this->userA, [
            'amount' => 250000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-04',
            'description' => 'Refund kelebihan bayar klien',
        ]);

        $this->assertEquals('refund', $refund->type);
        $this->assertTrue($refund->isIncomeRefund());
        $this->assertEquals(250000, $refund->totalAmount());
        $this->assertEquals(10750000, $this->bca->currentBalance());
    }

    public function test_expense_refund_reduces_budget_spent_amount_and_split_allocations(): void
    {
        $txService = app(TransactionService::class);

        $budgetMakan = Budget::create([
            'space_id' => $this->spaceA->id,
            'category_id' => $this->expenseCat->id,
            'year' => 2026,
            'month' => 12,
            'limit_amount' => 1000000,
        ]);

        $budgetBelanja = Budget::create([
            'space_id' => $this->spaceA->id,
            'category_id' => $this->shoppingCat->id,
            'year' => 2026,
            'month' => 12,
            'limit_amount' => 1000000,
        ]);

        $splitExpense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->expenseCat->id,
            'amount' => 500000,
            'transaction_date' => '2026-12-02',
            'description' => 'Makan + Belanja',
            'is_split' => true,
            'splits' => [
                ['category_id' => $this->expenseCat->id, 'amount' => 200000],
                ['category_id' => $this->shoppingCat->id, 'amount' => 300000],
            ],
        ]);

        $this->assertEquals(200000, $budgetMakan->spentAmount());
        $this->assertEquals(300000, $budgetBelanja->spentAmount());

        // Refund 50% (250.000) -> makan berkurang 100.000, belanja berkurang 150.000
        $refund = $txService->refundTransaction($splitExpense, $this->userA, [
            'amount' => 250000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-04',
        ]);

        $this->assertTrue($refund->isSplit());
        $this->assertEquals(100000, $budgetMakan->spentAmount());
        $this->assertEquals(150000, $budgetBelanja->spentAmount());
    }

    public function test_voiding_refund_restores_refundable_amount_and_blocks_voiding_original_while_refund_active(): void
    {
        $txService = app(TransactionService::class);
        $expense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->shoppingCat->id,
            'amount' => 400000,
            'transaction_date' => '2026-12-01',
            'description' => 'Headset',
        ]);

        $refund = $txService->refundTransaction($expense, $this->userA, [
            'amount' => 400000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-02',
        ]);

        // Tidak boleh void transaksi asal saat refund masih aktif
        try {
            $txService->voidTransaction($expense, $this->userA);
            $this->fail('Seharusnya melempar ValidationException saat transaksi masih memiliki refund aktif.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transaction', $e->errors());
        }

        // Void transaksi refund -> sisa refundable kembali 400.000
        $txService->voidTransaction($refund, $this->userA, 'Salah input refund');

        $expense->refresh();
        $this->assertEquals(0, $expense->refundedAmount());
        $this->assertEquals(400000, $expense->remainingRefundableAmount());
        $this->assertEquals(9600000, $this->bca->currentBalance());

        // Sekarang transaksi asal boleh di-void
        $txService->voidTransaction($expense, $this->userA);
        $this->assertEquals(10000000, $this->bca->currentBalance());
    }

    public function test_refund_cannot_be_directly_edited_and_other_space_is_forbidden(): void
    {
        $txService = app(TransactionService::class);
        $expense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->shoppingCat->id,
            'amount' => 150000,
            'transaction_date' => '2026-12-01',
            'description' => 'Buku',
        ]);

        $refund = $txService->refundTransaction($expense, $this->userA, [
            'amount' => 150000,
            'account_id' => $this->bca->id,
            'transaction_date' => '2026-12-02',
        ]);

        // User B tidak boleh me-refund transaksi Space A
        $this->actingAs($this->userB)
            ->withSession(['active_space_id' => $this->spaceB->id])
            ->post(route('transactions.refund', $expense), [
                'amount' => 50000,
                'account_id' => $this->bca->id,
                'transaction_date' => '2026-12-03',
            ])
            ->assertForbidden();

        // Edit langsung transaksi refund diarahkan kembali ke detail dengan pesan error
        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('transactions.edit', $refund))
            ->assertRedirect(route('transactions.show', $refund))
            ->assertSessionHas('error');
    }

    public function test_transactions_index_and_show_pages_render_refund_data_and_filter(): void
    {
        $txService = app(TransactionService::class);
        $expense = $txService->recordExpense($this->spaceA, $this->userA, [
            'account_id' => $this->bca->id,
            'category_id' => $this->shoppingCat->id,
            'amount' => 200000,
            'transaction_date' => '2026-12-01',
            'description' => 'Mouse Wireless',
        ]);

        $refund = $txService->refundTransaction($expense, $this->userA, [
            'amount' => 100000,
            'account_id' => $this->gopay->id,
            'transaction_date' => '2026-12-04',
            'description' => 'Refund Sebagian Mouse',
        ]);

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get('/transactions?type=refund')
            ->assertOk()
            ->assertSee('Refund Sebagian Mouse')
            ->assertDontSee('Mouse Wireless');

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('transactions.show', $expense))
            ->assertOk()
            ->assertSee('Refund Sebagian')
            ->assertSee('RIWAYAT REFUND TERKAIT')
            ->assertSee('Catat Refund Transaksi');

        $this->actingAs($this->userA)
            ->withSession(['active_space_id' => $this->spaceA->id])
            ->get(route('transactions.show', $refund))
            ->assertOk()
            ->assertSee('REFUND PENGELUARAN')
            ->assertSee('Lihat Transaksi Asal');
    }
}
