<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\CreditAccount;
use App\Models\CreditLimitHistory;
use App\Models\Space;
use App\Models\User;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditLimitManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $otherUser;

    protected Space $space;

    protected Space $otherSpace;

    protected Account $bankAccount;

    protected Category $expenseCategory;

    protected CreditAccount $creditCard;

    protected CreditService $creditService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();

        $this->space = Space::create([
            'name' => 'Ruang Limit Test',
            'type' => 'personal',
            'owner_id' => $this->user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->space->spaceMembers()->create([
            'user_id' => $this->user->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->otherSpace = Space::create([
            'name' => 'Ruang Orang Lain',
            'type' => 'personal',
            'owner_id' => $this->otherUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->otherSpace->spaceMembers()->create([
            'user_id' => $this->otherUser->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->bankAccount = Account::create([
            'space_id' => $this->space->id,
            'name' => 'Bank BCA',
            'type' => 'bank',
            'opening_balance' => 15000000,
            'opened_on' => '2026-01-01',
            'is_default' => true,
        ]);

        $this->expenseCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Belanja Umum',
            'type' => 'expense',
        ]);

        $this->creditService = app(CreditService::class);
        $this->creditCard = $this->creditService->createCreditAccount($this->space, [
            'name' => 'BCA Everyday Card',
            'type' => 'credit_card',
            'credit_limit' => 10000000,
            'billing_cycle_day' => 20,
            'due_day' => 5,
        ]);
    }

    public function test_advanced_extra_limit_on_account_supports_delta_target_scheduling_and_removal(): void
    {
        $futureStart = $this->space->now()->addDays(5)->toDateString();
        $futureEnd = $this->space->now()->addDays(15)->toDateString();

        // 1. Extra limit terjadwal untuk tanggal mendatang (belum aktif hari ini)
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $this->creditCard), [
                'input_mode' => 'delta',
                'extra_limit_amount' => '3.000.000',
                'starts_at' => $futureStart,
                'expires_at' => $futureEnd,
                'notes' => 'Extra limit perjalanan dinas',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $this->creditCard->refresh();
        $this->assertTrue($this->creditCard->isTemporaryLimitScheduled());
        $this->assertFalse($this->creditCard->hasActiveTemporaryLimit());
        $this->assertEquals(10000000.0, $this->creditCard->effectiveLimit());

        // 2. Ubah ke mode target total yang langsung aktif hari ini: 10jt -> target 15jt (+5jt)
        $today = $this->space->now()->toDateString();
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $this->creditCard), [
                'input_mode' => 'total',
                'target_total_limit' => '15.000.000',
                'starts_at' => $today,
                'expires_at' => $futureEnd,
                'notes' => 'Disetujui total sementara 15jt',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $this->creditCard->refresh();
        $this->assertTrue($this->creditCard->hasActiveTemporaryLimit());
        $this->assertEquals(5000000.0, $this->creditCard->activeTemporaryLimit());
        $this->assertEquals(15000000.0, $this->creditCard->effectiveLimit());
        $this->assertEquals(15000000.0, $this->creditCard->availableLimit());

        // 3. Target total <= limit permanen harus ditolak
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $this->creditCard), [
                'input_mode' => 'total',
                'target_total_limit' => '9.000.000',
            ])
            ->assertSessionHasErrors('target_total_limit');

        // 4. Hapus Extra Limit saat ini
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->delete(route('credit.accounts.extraLimit.destroy', $this->creditCard))
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $this->creditCard->refresh();
        $this->assertEquals(0.0, (float) $this->creditCard->temporary_limit);
        $this->assertEquals(10000000.0, $this->creditCard->effectiveLimit());

        $this->assertSame(3, CreditLimitHistory::where('credit_account_id', $this->creditCard->id)->count());
        $this->assertDatabaseHas('credit_limit_histories', [
            'credit_account_id' => $this->creditCard->id,
            'change_type' => 'extra_limit_removed',
            'previous_limit' => 5000000,
            'new_limit' => 0,
        ]);
    }

    public function test_advanced_extra_limit_on_shared_facility_expands_member_cards_pool(): void
    {
        $facility = $this->creditService->createCreditFacility($this->space, [
            'name' => 'BCA Combined Pool',
            'total_limit' => 20000000,
        ]);

        $cardA = $this->creditService->createCreditAccount($this->space, [
            'name' => 'BCA KrisFlyer',
            'type' => 'credit_card',
            'credit_facility_id' => $facility->id,
        ]);

        $cardB = $this->creditService->createCreditAccount($this->space, [
            'name' => 'BCA Visa Black',
            'type' => 'credit_card',
            'credit_facility_id' => $facility->id,
        ]);

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.facilities.extraLimit', $facility), [
                'input_mode' => 'delta',
                'extra_limit_amount' => '6.000.000',
                'expires_at' => $this->space->now()->addDays(10)->toDateString(),
                'notes' => 'Extra limit pool liburan',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $facility->refresh();
        $cardA->refresh();
        $cardB->refresh();

        $this->assertEquals(26000000.0, $facility->effectiveLimit());
        $this->assertEquals(26000000.0, $facility->availableLimit());
        $this->assertEquals(26000000.0, $cardA->effectiveLimit());
        $this->assertEquals(26000000.0, $cardA->availableLimit());
        $this->assertEquals(26000000.0, $cardB->availableLimit());
        // Total space limit = 10M (standalone) + 26M (facility) = 36M
        $this->assertEquals(36000000.0, $this->space->fresh()->totalCreditLimit());

        // Remove facility extra limit
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->delete(route('credit.facilities.extraLimit.destroy', $facility))
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']));

        $this->assertEquals(20000000.0, $facility->fresh()->effectiveLimit());
        $this->assertEquals(20000000.0, $cardA->fresh()->availableLimit());
    }

    public function test_new_limit_upgrade_and_downgrade_on_account_updates_permanent_limit_and_logs_history(): void
    {
        // Pasang Extra Limit +5jt dulu lalu upgrade permanen dengan reset_extra_limit=1
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $this->creditCard), [
                'input_mode' => 'delta',
                'extra_limit_amount' => '5.000.000',
            ])
            ->assertSessionHasNoErrors();

        // 1. Upgrade via target mode: 10M -> 15M & reset extra limit aktif
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $this->creditCard), [
                'action_type' => 'upgrade',
                'input_mode' => 'target',
                'new_limit' => '15.000.000',
                'reset_extra_limit' => '1',
                'effective_date' => '2026-12-09',
                'notes' => 'Upgrade permanen disetujui BCA',
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $this->creditCard->refresh();
        $this->assertEquals(15000000.0, $this->creditCard->credit_limit);
        $this->assertEquals(0.0, (float) $this->creditCard->temporary_limit);
        $this->assertEquals(15000000.0, $this->creditCard->effectiveLimit());

        // 2. Upgrade via delta mode: +3jt -> 18jt
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $this->creditCard), [
                'action_type' => 'upgrade',
                'input_mode' => 'delta',
                'adjustment_amount' => '3.000.000',
                'effective_date' => '2026-12-09',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(18000000.0, $this->creditCard->fresh()->credit_limit);

        // Pakai kartu sebesar Rp 6.000.000 lalu downgrade ke Rp 4.000.000 (over-limit)
        $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $this->creditCard->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Pembelian Sebelum Downgrade',
            'total_amount' => 6000000,
            'tenor' => 3,
            'start_date' => '2026-12-01',
        ]);

        // 3. Downgrade ke 4jt (< terpakai 6jt) tetap diizinkan, sisa limit = 0
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $this->creditCard), [
                'action_type' => 'downgrade',
                'input_mode' => 'target',
                'new_limit' => '4.000.000',
                'notes' => 'Downgrade plafon kartu',
            ])
            ->assertSessionHasNoErrors();

        $this->creditCard->refresh();
        $this->assertEquals(4000000.0, $this->creditCard->credit_limit);
        $this->assertEquals(6000000.0, $this->creditCard->currentLiability());
        $this->assertEquals(0.0, $this->creditCard->availableLimit());

        $this->assertDatabaseHas('credit_limit_histories', [
            'credit_account_id' => $this->creditCard->id,
            'change_type' => 'upgrade',
            'previous_limit' => 10000000,
            'new_limit' => 15000000,
            'delta_amount' => 5000000,
        ]);
        $this->assertDatabaseHas('credit_limit_histories', [
            'credit_account_id' => $this->creditCard->id,
            'change_type' => 'downgrade',
            'previous_limit' => 18000000,
            'new_limit' => 4000000,
            'delta_amount' => -14000000,
        ]);

        // 4. Validasi arah: downgrade >= limit sekarang ditolak
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $this->creditCard), [
                'action_type' => 'downgrade',
                'input_mode' => 'target',
                'new_limit' => '5.000.000',
            ])
            ->assertSessionHasErrors('new_limit');
    }

    public function test_new_limit_on_facility_and_shared_card_without_sub_limit_and_view_renders_histories(): void
    {
        $facility = $this->creditService->createCreditFacility($this->space, [
            'name' => 'Mandiri Combined',
            'total_limit' => 20000000,
        ]);
        $sharedCard = $this->creditService->createCreditAccount($this->space, [
            'name' => 'Mandiri JCB Precious',
            'type' => 'credit_card',
            'credit_facility_id' => $facility->id,
        ]);

        // Upgrade fasilitas langsung: 20M -> 30M
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.facilities.newLimit', $facility), [
                'action_type' => 'upgrade',
                'input_mode' => 'target',
                'new_limit' => '30.000.000',
                'notes' => 'Upgrade pool tahunan',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(30000000.0, $facility->fresh()->total_limit);

        // Downgrade melalui sharedCard (tanpa sub-limit) harus meneruskan perubahan ke total_limit fasilitas: 30M -> 25M
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $sharedCard), [
                'action_type' => 'downgrade',
                'input_mode' => 'delta',
                'adjustment_amount' => '5.000.000',
                'notes' => 'Downgrade pool bersama',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals(25000000.0, $facility->fresh()->total_limit);

        // Halaman /credit merender kontrol Kelola Limit & tabel Riwayat Perubahan Limit
        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.index'));

        $response->assertOk();
        $response->assertSee('Kelola Limit', false);
        $response->assertSee('Riwayat Perubahan Limit', false);
        $response->assertSee('Upgrade Limit', false);
        $response->assertSee('Downgrade Limit', false);
        $response->assertSee('Upgrade pool tahunan', false);
    }

    public function test_loan_account_and_unauthorized_user_are_blocked_from_limit_endpoints(): void
    {
        $loanAccount = $this->creditService->createCreditAccount($this->space, [
            'name' => 'KTA Non-Limit',
            'type' => 'loan',
        ]);

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $loanAccount), [
                'input_mode' => 'delta',
                'extra_limit_amount' => 1000000,
            ])
            ->assertSessionHasErrors('credit_account');

        $this->actingAs($this->otherUser)
            ->withSession(['active_space_id' => $this->otherSpace->id])
            ->post(route('credit.accounts.newLimit', $this->creditCard), [
                'action_type' => 'upgrade',
                'input_mode' => 'target',
                'new_limit' => 20000000,
            ])
            ->assertForbidden();
    }

    public function test_limit_backed_loan_supports_limit_enforcement_management_and_ui_displays(): void
    {
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Kredivo Limit Tunai',
                'type' => 'loan',
                'has_limit' => '1',
            ])
            ->assertSessionHasErrors('credit_limit');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Kredivo Limit Tunai',
                'type' => 'loan',
                'has_limit' => '1',
                'credit_limit' => '5.000.000',
                'billing_cycle_day' => 25,
                'due_day' => 10,
            ])
            ->assertRedirect(route('credit.index', ['tab' => 'accounts']))
            ->assertSessionHasNoErrors();

        $loanWithLimit = CreditAccount::where('name', 'Kredivo Limit Tunai')->firstOrFail();

        $this->assertTrue($loanWithLimit->has_limit);
        $this->assertTrue($loanWithLimit->usesCreditLimit());
        $this->assertFalse($loanWithLimit->isNonLimitLoan());
        $this->assertEquals(5000000.0, $loanWithLimit->effectiveLimit());
        $this->assertEquals(5000000.0, $loanWithLimit->availableLimit());
        $this->assertTrue($loanWithLimit->ledgerAccount->usesCreditLimit());
        $this->assertEquals(5000000.0, $loanWithLimit->ledgerAccount->availableLimit());

        $this->space->refresh();
        $this->assertEquals(15000000.0, $this->space->totalCreditLimit());

        // Pembelian melebihi plafon limit pinjaman (6jt > 5jt) ditolak
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.purchases.store'), [
                'credit_account_id' => $loanWithLimit->id,
                'category_id' => $this->expenseCategory->id,
                'name' => 'Pencairan Tunai Over Limit',
                'total_amount' => 6000000,
                'tenor' => 3,
                'start_date' => '2026-12-01',
            ])
            ->assertSessionHasErrors('total_amount');

        // Pembelian dalam limit (2jt) berhasil
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.purchases.store'), [
                'credit_account_id' => $loanWithLimit->id,
                'category_id' => $this->expenseCategory->id,
                'name' => 'Dana Darurat 2 Juta',
                'total_amount' => 2000000,
                'tenor' => 2,
                'start_date' => '2026-12-01',
            ])
            ->assertSessionHasNoErrors();

        $loanWithLimit->refresh();
        $this->assertEquals(2000000.0, $loanWithLimit->currentLiability());
        $this->assertEquals(3000000.0, $loanWithLimit->availableLimit());
        $this->assertEquals(2000000.0, $this->space->fresh()->creditLimitLiabilities());

        // Extra Limit dan New Limit (Upgrade) diizinkan untuk pinjaman dengan limit
        $today = $this->space->now()->toDateString();
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $loanWithLimit), [
                'input_mode' => 'delta',
                'extra_limit_amount' => '1.000.000',
                'starts_at' => $today,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.newLimit', $loanWithLimit), [
                'action_type' => 'upgrade',
                'input_mode' => 'target',
                'new_limit' => '7.000.000',
            ])
            ->assertSessionHasNoErrors();

        $loanWithLimit->refresh();
        $this->assertEquals(8000000.0, $loanWithLimit->effectiveLimit());
        $this->assertEquals(6000000.0, $loanWithLimit->availableLimit());

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.index', ['tab' => 'accounts']))
            ->assertOk()
            ->assertSee('Pinjaman (Dengan Limit)')
            ->assertSee('2 akun berlimit aktif')
            ->assertSee('Kelola Limit');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.purchases.create'))
            ->assertOk()
            ->assertSee('Kredivo Limit Tunai (Sisa Limit:')
            ->assertSee('data-is-loan="0"', false);

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('credit.accounts.statement', $loanWithLimit))
            ->assertOk()
            ->assertSee('Sisa Limit Pinjaman')
            ->assertDontSee('Pinjaman tanpa limit');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('Sisa Limit');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Sisa Limit');
    }

    public function test_loan_can_toggle_between_non_limit_and_limit_backed_via_update(): void
    {
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.store'), [
                'name' => 'Pinjaman Fleksibel',
                'type' => 'loan',
                'has_limit' => '0',
                'billing_cycle_day' => 15,
                'due_day' => 28,
            ])
            ->assertSessionHasNoErrors();

        $loan = CreditAccount::where('name', 'Pinjaman Fleksibel')->firstOrFail();
        $this->assertFalse($loan->has_limit);
        $this->assertTrue($loan->isNonLimitLoan());
        $this->assertEquals(0.0, (float) $loan->credit_limit);

        $this->creditService->recordCreditPurchase($this->space, $this->user, [
            'credit_account_id' => $loan->id,
            'category_id' => $this->expenseCategory->id,
            'name' => 'Cicilan Awal',
            'total_amount' => 1500000,
            'tenor' => 3,
            'start_date' => '2026-12-01',
        ]);

        // Aktifkan plafon limit lewat edit akun
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('credit.accounts.update', $loan), [
                'name' => 'Pinjaman Fleksibel',
                'type' => 'loan',
                'has_limit' => '1',
                'credit_limit' => '4.000.000',
                'billing_cycle_day' => 15,
                'due_day' => 28,
            ])
            ->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertTrue($loan->has_limit);
        $this->assertTrue($loan->usesCreditLimit());
        $this->assertEquals(4000000.0, (float) $loan->credit_limit);
        $this->assertEquals(2500000.0, $loan->availableLimit());

        // Tambah Extra Limit lalu matikan opsi limit kembali ke Non-Limit
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('credit.accounts.extraLimit', $loan), [
                'input_mode' => 'delta',
                'extra_limit_amount' => '1.000.000',
                'starts_at' => $this->space->now()->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->put(route('credit.accounts.update', $loan), [
                'name' => 'Pinjaman Fleksibel',
                'type' => 'loan',
                'has_limit' => '0',
                'billing_cycle_day' => 15,
                'due_day' => 28,
            ])
            ->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertFalse($loan->has_limit);
        $this->assertTrue($loan->isNonLimitLoan());
        $this->assertEquals(0.0, (float) $loan->credit_limit);
        $this->assertEquals(0.0, (float) $loan->temporary_limit);
        $this->assertEquals(0.0, $loan->availableLimit());

        $this->assertDatabaseHas('credit_limit_histories', [
            'credit_account_id' => $loan->id,
            'change_type' => 'downgrade',
            'previous_limit' => 4000000,
            'new_limit' => 0,
        ]);
        $this->assertDatabaseHas('credit_limit_histories', [
            'credit_account_id' => $loan->id,
            'change_type' => 'extra_limit_removed',
            'previous_limit' => 1000000,
            'new_limit' => 0,
        ]);
    }
}
