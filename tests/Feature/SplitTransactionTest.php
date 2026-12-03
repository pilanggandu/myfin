<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Space;
use App\Models\User;
use App\Services\AdvancedAnalyticsService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SplitTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $otherUser;

    private Space $space;

    private Space $otherSpace;

    private Account $bankAccount;

    private Category $generalCategory;

    private Category $foodCategory;

    private Category $personalCategory;

    private Member $memberMe;

    private Member $memberFamily;

    private TransactionService $transactionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Gilan Tester',
            'email' => 'gilan@example.com',
        ]);

        $this->space = Space::create([
            'name' => 'Keluarga Gilan',
            'type' => 'family',
            'owner_id' => $this->user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->space->members()->attach($this->user->id, ['role' => 'owner', 'status' => 'active']);

        $this->otherUser = User::factory()->create([
            'name' => 'Stranger',
            'email' => 'stranger@example.com',
        ]);
        $this->otherSpace = Space::create([
            'name' => 'Ruang Lain',
            'type' => 'personal',
            'owner_id' => $this->otherUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->otherSpace->members()->attach($this->otherUser->id, ['role' => 'owner', 'status' => 'active']);

        $this->bankAccount = Account::create([
            'space_id' => $this->space->id,
            'name' => 'BCA Utama',
            'type' => 'bank',
            'currency' => 'IDR',
            'opening_balance' => 5000000,
            'opened_on' => '2026-01-01',
            'is_active' => true,
        ]);

        $this->generalCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Belanja Supermarket',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $this->foodCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Bahan Makanan & Dapur',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $this->personalCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Kebutuhan Pribadi',
            'type' => 'expense',
            'is_active' => true,
        ]);

        $this->memberMe = Member::create([
            'space_id' => $this->space->id,
            'name' => 'Gilan',
            'role' => 'me',
            'color' => '#0f4c3a',
            'is_active' => true,
        ]);

        $this->memberFamily = Member::create([
            'space_id' => $this->space->id,
            'name' => 'Keluarga',
            'role' => 'family',
            'color' => '#d97706',
            'is_active' => true,
        ]);

        $this->transactionService = app(TransactionService::class);
    }

    public function test_it_can_split_an_existing_expense_transaction_into_multiple_categories_and_members(): void
    {
        $transaction = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 300000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Struk Belanja Supermarket Bulanan',
        ]);

        $this->assertFalse($transaction->isSplit());
        $this->assertCount(0, $transaction->splits);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.split', $transaction), [
                'splits' => [
                    [
                        'category_id' => $this->foodCategory->id,
                        'member_id' => $this->memberFamily->id,
                        'amount' => 200000,
                        'notes' => 'Bahan masakan & sembako rumah',
                    ],
                    [
                        'category_id' => $this->personalCategory->id,
                        'member_id' => $this->memberMe->id,
                        'amount' => 100000,
                        'notes' => 'Snack dan sabun cuci muka',
                    ],
                ],
            ]);

        $response->assertRedirect(route('transactions.show', $transaction));
        $response->assertSessionHas('success');

        $transaction->refresh();
        $this->assertTrue($transaction->isSplit());
        $this->assertCount(2, $transaction->splits);
        $this->assertEquals(300000.0, $transaction->splitTotal());
        $this->assertTrue($transaction->isSplitBalanced());

        $split1 = $transaction->splits->firstWhere('category_id', $this->foodCategory->id);
        $this->assertNotNull($split1);
        $this->assertEquals(200000.0, (float) $split1->amount);
        $this->assertEquals($this->memberFamily->id, $split1->member_id);
        $this->assertEquals('Bahan masakan & sembako rumah', $split1->notes);

        $split2 = $transaction->splits->firstWhere('category_id', $this->personalCategory->id);
        $this->assertNotNull($split2);
        $this->assertEquals(100000.0, (float) $split2->amount);
        $this->assertEquals($this->memberMe->id, $split2->member_id);
    }

    public function test_it_fails_validation_when_split_allocations_sum_does_not_equal_transaction_total(): void
    {
        $transaction = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 300000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Supermarket',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->from(route('transactions.show', $transaction))
            ->post(route('transactions.split', $transaction), [
                'splits' => [
                    [
                        'category_id' => $this->foodCategory->id,
                        'amount' => 200000,
                    ],
                    [
                        'category_id' => $this->personalCategory->id,
                        'amount' => 50000, // Total 250.000 vs 300.000 -> Kurang 50.000
                    ],
                ],
            ]);

        $response->assertRedirect(route('transactions.show', $transaction));
        $response->assertSessionHasErrors(['splits']);

        $transaction->refresh();
        $this->assertFalse($transaction->isSplit());
        $this->assertCount(0, $transaction->splits);
    }

    public function test_it_fails_validation_with_less_than_two_split_rows(): void
    {
        $transaction = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 150000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Minimarket',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.split', $transaction), [
                'splits' => [
                    [
                        'category_id' => $this->foodCategory->id,
                        'amount' => 150000,
                    ],
                ],
            ]);

        $response->assertSessionHasErrors(['splits']);
        $transaction->refresh();
        $this->assertFalse($transaction->isSplit());
    }

    public function test_it_can_unsplit_a_split_transaction_and_restore_single_category(): void
    {
        $transaction = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 100000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Makan & Snack',
        ]);

        $this->transactionService->splitTransaction($transaction, $this->user, [
            ['category_id' => $this->foodCategory->id, 'amount' => 60000],
            ['category_id' => $this->personalCategory->id, 'amount' => 40000],
        ]);

        $this->assertTrue($transaction->fresh()->isSplit());

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.unsplit', $transaction), [
                'fallback_category_id' => $this->foodCategory->id,
            ]);

        $response->assertRedirect(route('transactions.show', $transaction));
        $response->assertSessionHas('success');

        $transaction->refresh();
        $this->assertFalse($transaction->isSplit());
        $this->assertCount(0, $transaction->splits);
        $this->assertEquals($this->foodCategory->id, $transaction->category_id);
    }

    public function test_it_correctly_impacts_category_budgets_without_double_counting(): void
    {
        $year = (int) now()->format('Y');
        $month = (int) now()->format('n');

        $foodBudget = Budget::create([
            'space_id' => $this->space->id,
            'category_id' => $this->foodCategory->id,
            'year' => $year,
            'month' => $month,
            'limit_amount' => 500000,
        ]);

        $personalBudget = Budget::create([
            'space_id' => $this->space->id,
            'category_id' => $this->personalCategory->id,
            'year' => $year,
            'month' => $month,
            'limit_amount' => 300000,
        ]);

        // Awalnya spent = 0
        $this->assertEquals(0, $foodBudget->spentAmount());
        $this->assertEquals(0, $personalBudget->spentAmount());

        // Catat satu transaksi struk Rp 250.000 dengan kategori umum (bukan food dan bukan personal)
        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 250000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Campuran',
        ]);

        // Belum di-split, foodBudget dan personalBudget masih 0
        $this->assertEquals(0, $foodBudget->spentAmount());
        $this->assertEquals(0, $personalBudget->spentAmount());

        // Sekarang kita split: Food = 175.000, Personal = 75.000
        $this->transactionService->splitTransaction($tx, $this->user, [
            ['category_id' => $this->foodCategory->id, 'amount' => 175000],
            ['category_id' => $this->personalCategory->id, 'amount' => 75000],
        ]);

        // Verifikasi spent budget masing-masing kategori
        $this->assertEquals(175000, $foodBudget->spentAmount());
        $this->assertEquals(75000, $personalBudget->spentAmount());
        $this->assertEquals(325000, $foodBudget->remainingAmount());
        $this->assertEquals(225000, $personalBudget->remainingAmount());
    }

    public function test_it_can_record_a_new_transaction_with_splits_directly_on_create(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.store'), [
                'type' => 'expense',
                'account_id' => $this->bankAccount->id,
                'amount' => 200000,
                'transaction_date' => now()->toDateString(),
                'description' => 'Belanja Langsung Split',
                'is_split' => 1,
                'splits' => [
                    [
                        'category_id' => $this->foodCategory->id,
                        'amount' => 120000,
                        'member_id' => $this->memberFamily->id,
                        'notes' => 'Kebutuhan beras',
                    ],
                    [
                        'category_id' => $this->personalCategory->id,
                        'amount' => 80000,
                        'member_id' => $this->memberMe->id,
                        'notes' => 'Kopi bubuk',
                    ],
                ],
            ]);

        $response->assertRedirect(route('transactions.index'));
        $response->assertSessionHas('success');

        $tx = FinancialTransaction::where('space_id', $this->space->id)
            ->where('description', 'Belanja Langsung Split')
            ->first();

        $this->assertNotNull($tx);
        $this->assertTrue($tx->isSplit());
        $this->assertCount(2, $tx->splits);
        $this->assertEquals(200000.0, $tx->splitTotal());
    }

    public function test_it_forbids_unauthorized_user_from_splitting_transaction(): void
    {
        $transaction = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 100000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Makan Siang',
        ]);

        $response = $this->actingAs($this->otherUser)
            ->withSession(['active_space_id' => $this->otherSpace->id])
            ->post(route('transactions.split', $transaction), [
                'splits' => [
                    ['category_id' => $this->foodCategory->id, 'amount' => 50000],
                    ['category_id' => $this->personalCategory->id, 'amount' => 50000],
                ],
            ]);

        $response->assertForbidden();
    }

    public function test_it_displays_split_badges_in_index_and_split_table_in_show_page(): void
    {
        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 150000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Superindo',
        ]);

        $this->transactionService->splitTransaction($tx, $this->user, [
            ['category_id' => $this->foodCategory->id, 'amount' => 90000, 'notes' => 'Sayuran'],
            ['category_id' => $this->personalCategory->id, 'amount' => 60000, 'notes' => 'Sabun'],
        ]);

        $indexResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index'));

        $indexResponse->assertOk();
        $indexResponse->assertSee('Pisah (2)');

        $showResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.show', $tx));

        $showResponse->assertOk();
        $showResponse->assertSee('RINCIAN PEMISAHAN TRANSAKSI');
        $showResponse->assertSee('Bahan Makanan &amp; Dapur', false);
        $showResponse->assertSee('Kebutuhan Pribadi');
        $showResponse->assertSee('Sayuran');
        $showResponse->assertSee('Sabun');
        $showResponse->assertSee('Kelola Alokasi');
        $showResponse->assertSee('Batalkan Split');
    }

    public function test_it_rejects_unbalanced_splits_when_storing_transaction(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.store'), [
                'type' => 'expense',
                'transaction_date' => now()->toDateString(),
                'description' => 'Split Tidak Seimbang',
                'amount' => 200000,
                'account_id' => $this->bankAccount->id,
                'is_split' => 1,
                'splits' => [
                    ['category_id' => $this->foodCategory->id, 'amount' => 100000],
                    ['category_id' => $this->personalCategory->id, 'amount' => 50000],
                ],
            ]);

        $response->assertSessionHasErrors('splits');
        $this->assertDatabaseMissing('financial_transactions', [
            'space_id' => $this->space->id,
            'description' => 'Split Tidak Seimbang',
        ]);
    }

    public function test_it_can_create_split_income_transaction_directly_without_primary_category(): void
    {
        $salaryCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Gaji Pokok',
            'type' => 'income',
            'is_active' => true,
        ]);
        $bonusCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Bonus Proyek',
            'type' => 'income',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.store'), [
                'type' => 'income',
                'transaction_date' => now()->toDateString(),
                'description' => 'Transfer Gaji dan Bonus',
                'amount' => 500000,
                'account_id' => $this->bankAccount->id,
                'is_split' => 1,
                'splits' => [
                    ['category_id' => $salaryCategory->id, 'amount' => 350000, 'notes' => 'Gaji'],
                    ['category_id' => $bonusCategory->id, 'amount' => 150000, 'notes' => 'Bonus'],
                ],
            ]);

        $response->assertRedirect(route('transactions.index'));
        $response->assertSessionHas('success');

        $tx = FinancialTransaction::where('space_id', $this->space->id)
            ->where('description', 'Transfer Gaji dan Bonus')
            ->firstOrFail();

        $this->assertTrue($tx->isSplit());
        $this->assertEquals($salaryCategory->id, $tx->category_id);
        $this->assertCount(2, $tx->splits);
        $this->assertEquals(500000.0, $tx->splitTotal());
    }

    public function test_it_displays_split_category_names_in_index_and_renders_edit_page(): void
    {
        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 150000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Bulanan Multi Kategori',
        ]);

        $this->transactionService->splitTransaction($tx, $this->user, [
            ['category_id' => $this->foodCategory->id, 'amount' => 90000, 'notes' => 'Sembako'],
            ['category_id' => $this->personalCategory->id, 'amount' => 60000, 'notes' => 'Toiletries'],
        ]);

        $indexResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index'));

        $indexResponse->assertOk();
        $indexResponse->assertSee('Pisah (2)');
        $indexResponse->assertSee('Bahan Makanan &amp; Dapur', false);
        $indexResponse->assertSee('Kebutuhan Pribadi');

        $editResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.edit', $tx));

        $editResponse->assertOk();
        $editResponse->assertSee('Pisahkan ke beberapa kategori / member (Split Transaction)');
        $editResponse->assertSee('id="isSplitCheckbox"', false);
        $editResponse->assertSee('Sembako');
        $editResponse->assertSee('Toiletries');
    }

    public function test_it_can_convert_to_split_edit_splits_and_unsplit_via_update_endpoint(): void
    {
        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 100000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Belanja Awal Tunggal',
        ]);

        // 1. Konversi transaksi tunggal menjadi multi-kategori saat koreksi/edit
        $splitUpdateResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('transactions.update', $tx), [
                'version' => $tx->version,
                'type' => 'expense',
                'transaction_date' => $tx->transaction_date->toDateString(),
                'description' => 'Belanja Dikoreksi Split',
                'amount' => 180000,
                'account_id' => $this->bankAccount->id,
                'is_split' => 1,
                'splits' => [
                    [
                        'category_id' => $this->foodCategory->id,
                        'member_id' => $this->memberMe->id,
                        'amount' => 120000,
                        'notes' => 'Beras & Lauk',
                    ],
                    [
                        'category_id' => $this->personalCategory->id,
                        'member_id' => $this->memberFamily->id,
                        'amount' => 60000,
                        'notes' => 'Sabun & Odol',
                    ],
                ],
                'reason' => 'Memecah nota ke 2 kategori',
            ]);

        $splitUpdateResponse->assertRedirect(route('transactions.show', $tx));
        $splitUpdateResponse->assertSessionHas('success');

        $tx->refresh()->load('splits', 'entries');
        $this->assertTrue($tx->isSplit());
        $this->assertEquals(180000.0, $tx->totalAmount());
        $this->assertEquals($this->foodCategory->id, $tx->category_id);
        $this->assertCount(2, $tx->splits);
        $this->assertEquals(180000.0, $tx->splitTotal());
        $this->assertEquals(4820000, $this->bankAccount->fresh()->currentBalance());

        // 2. Kembalikan ke satu kategori (unsplit) lewat form edit
        $unsplitUpdateResponse = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('transactions.update', $tx), [
                'version' => $tx->version,
                'type' => 'expense',
                'transaction_date' => $tx->transaction_date->toDateString(),
                'description' => 'Belanja Kembali Tunggal',
                'amount' => 125000,
                'account_id' => $this->bankAccount->id,
                'category_id' => $this->generalCategory->id,
                'is_split' => 0,
                'reason' => 'Gabungkan kembali menjadi satu kategori',
            ]);

        $unsplitUpdateResponse->assertRedirect(route('transactions.show', $tx));
        $unsplitUpdateResponse->assertSessionHas('success');

        $tx->refresh()->load('splits', 'entries');
        $this->assertFalse($tx->isSplit());
        $this->assertCount(0, $tx->splits);
        $this->assertEquals($this->generalCategory->id, $tx->category_id);
        $this->assertEquals(125000.0, $tx->totalAmount());
        $this->assertEquals(4875000, $this->bankAccount->fresh()->currentBalance());
    }

    public function test_it_rejects_unbalanced_splits_when_updating_transaction(): void
    {
        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 100000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Transaksi Koreksi Invalid',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('transactions.update', $tx), [
                'version' => $tx->version,
                'type' => 'expense',
                'transaction_date' => $tx->transaction_date->toDateString(),
                'description' => 'Transaksi Koreksi Invalid',
                'amount' => 100000,
                'account_id' => $this->bankAccount->id,
                'is_split' => 1,
                'splits' => [
                    ['category_id' => $this->foodCategory->id, 'amount' => 40000],
                    ['category_id' => $this->personalCategory->id, 'amount' => 40000],
                ],
            ]);

        $response->assertSessionHasErrors('splits');
        $this->assertFalse($tx->fresh()->isSplit());
    }

    public function test_advanced_analytics_aggregates_split_categories_without_double_counting(): void
    {
        $today = now()->toDateString();

        // Transaksi tunggal ke kategori makanan (50.000)
        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 50000,
            'transaction_date' => $today,
            'description' => 'Warung Makan',
        ]);

        // Transaksi split (150.000): kategori utama generalCategory tidak boleh terhitung ganda
        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bankAccount->id,
            'category_id' => $this->generalCategory->id,
            'amount' => 150000,
            'transaction_date' => $today,
            'description' => 'Split Belanja Harian',
            'is_split' => true,
            'splits' => [
                ['category_id' => $this->foodCategory->id, 'amount' => 100000],
                ['category_id' => $this->personalCategory->id, 'amount' => 50000],
            ],
        ]);

        $analytics = app(AdvancedAnalyticsService::class);
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $year = (int) now()->format('Y');
        $month = (int) now()->format('n');

        foreach ([null, $this->bankAccount->id] as $accountFilter) {
            $report = $analytics->build($this->space, $start, $end, $year, $month, 'month', 6, $accountFilter);
            $byId = $report['categoryAnalysis']['items']->keyBy('id');

            $this->assertEquals(150000, $byId->get($this->foodCategory->id)?->current_amount);
            $this->assertEquals(50000, $byId->get($this->personalCategory->id)?->current_amount);
            $this->assertNull($byId->get($this->generalCategory->id));
        }
    }
}
