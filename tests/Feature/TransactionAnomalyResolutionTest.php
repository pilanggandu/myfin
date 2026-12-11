<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Space;
use App\Models\TransactionAnomalyResolution;
use App\Models\User;
use App\Services\DataCleanService;
use App\Services\TransactionAnomalyService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TransactionAnomalyResolutionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Space $space;

    private Account $bca;

    private Category $foodCategory;

    private Category $techCategory;

    private TransactionService $transactionService;

    private TransactionAnomalyService $anomalyService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@example.com']);
        $this->space = Space::create([
            'name' => 'Ruang Pribadi',
            'type' => 'personal',
            'owner_id' => $this->user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $this->space->members()->attach($this->user->id, ['role' => 'owner', 'status' => 'active']);

        $this->bca = Account::create([
            'space_id' => $this->space->id,
            'name' => 'BCA Utama',
            'type' => 'bank',
            'opening_balance' => 20000000,
            'opened_on' => '2026-01-01',
        ]);

        $this->foodCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Makan & Minum',
            'type' => 'expense',
        ]);

        $this->techCategory = Category::create([
            'space_id' => $this->space->id,
            'name' => 'Elektronik',
            'type' => 'expense',
        ]);

        $this->transactionService = app(TransactionService::class);
        $this->anomalyService = app(TransactionAnomalyService::class);
    }

    public function test_resolving_duplicate_clears_both_transactions_but_still_detects_new_third_duplicate(): void
    {
        Carbon::setTestNow('2026-12-11 09:00:00');

        $tx1 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 35000,
            'transaction_date' => '2026-12-11',
            'description' => 'Kopi Susu',
        ]);

        $tx2 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 35000,
            'transaction_date' => '2026-12-11',
            'description' => 'Kopi Susu',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $tx1), [
                'anomaly_types' => ['duplicate'],
                'reason' => 'Memang beli dua gelas terpisah',
            ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'resolutions_count' => 1,
            ]);

        $this->assertDatabaseHas('transaction_anomaly_resolutions', [
            'space_id' => $this->space->id,
            'transaction_id' => $tx1->id,
            'anomaly_type' => TransactionAnomalyResolution::TYPE_DUPLICATE,
            'scope' => TransactionAnomalyResolution::SCOPE_TRANSACTION,
            'reason' => 'Memang beli dua gelas terpisah',
            'resolved_by' => $this->user->id,
            'reopened_at' => null,
        ]);

        // Version transaksi tidak boleh berubah agar optimistic lock tidak terganggu
        $this->assertSame(1, $tx1->fresh()->version);

        $this->assertDatabaseHas('activity_logs', [
            'space_id' => $this->space->id,
            'module' => 'transaction',
            'action' => 'anomaly_resolved',
            'subject_id' => $tx1->id,
        ]);

        // Kedua sisi pasangan tidak lagi dianggap duplikat
        $spaceAnomalies = $this->anomalyService->detectAnomaliesForSpace($this->space, '2026-12-01', '2026-12-31');
        $this->assertSame(0, $spaceAnomalies['summary']['duplicate_count']);
        $this->assertSame(1, $spaceAnomalies['summary']['resolved_count']);
        $this->assertFalse($this->anomalyService->detectAnomaliesForSingleTransaction($tx1)['is_duplicate']);
        $this->assertFalse($this->anomalyService->detectAnomaliesForSingleTransaction($tx2)['is_duplicate']);

        // Transaksi ke-3 identik yang dicatat belakangan tetap harus terdeteksi duplikat
        $tx3 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 35000,
            'transaction_date' => '2026-12-11',
            'description' => 'Kopi Susu',
        ]);

        $detailTx3 = $this->anomalyService->detectAnomaliesForSingleTransaction($tx3);
        $this->assertTrue($detailTx3['is_duplicate']);
        $this->assertContains($tx1->id, $detailTx3['duplicate_with']);
        $this->assertContains($tx2->id, $detailTx3['duplicate_with']);
    }

    public function test_resolving_outlier_hides_alert_across_views_and_analytics(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');

        // Baseline November lebih tinggi dari total Desember agar tidak memicu lonjakan kategori
        foreach (['02', '08', '15', '22'] as $day) {
            $this->transactionService->recordExpense($this->space, $this->user, [
                'account_id' => $this->bca->id,
                'category_id' => $this->foodCategory->id,
                'amount' => 450000,
                'transaction_date' => "2026-11-{$day}",
                'description' => 'Konsumsi November',
            ]);
        }

        foreach (['01', '03', '05', '07'] as $day) {
            $this->transactionService->recordExpense($this->space, $this->user, [
                'account_id' => $this->bca->id,
                'category_id' => $this->foodCategory->id,
                'amount' => 40000,
                'transaction_date' => "2026-12-{$day}",
                'description' => 'Makan Harian',
            ]);
        }

        $outlierTx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 1500000,
            'transaction_date' => '2026-12-12',
            'description' => 'Traktir Tim Proyek',
        ]);

        $this->assertTrue($this->anomalyService->detectAnomaliesForSingleTransaction($outlierTx)['is_outlier']);

        $this->actingAs($this->user)
            ->from(route('transactions.show', $outlierTx))
            ->withSession(['active_space_id' => $this->space->id])
            ->post(route('transactions.resolve-anomaly', $outlierTx), [
                'anomaly_types' => ['outlier'],
                'reason' => 'Acara makan tim akhir tahun',
            ])
            ->assertRedirect(route('transactions.show', $outlierTx))
            ->assertSessionHas('success');

        $afterDetail = $this->anomalyService->detectAnomaliesForSingleTransaction($outlierTx);
        $this->assertFalse($afterDetail['is_outlier']);
        $this->assertFalse($afterDetail['has_anomaly']);

        $spaceResult = $this->anomalyService->detectAnomaliesForSpace($this->space, '2026-12-01', '2026-12-31');
        $this->assertSame(0, $spaceResult['summary']['outlier_count']);
        $this->assertNotContains($outlierTx->id, $spaceResult['outlier_ids']);

        // Tidak muncul pada filter outlier, tetapi muncul pada filter resolved
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index', ['unusual' => 'outlier']))
            ->assertOk()
            ->assertDontSee('Traktir Tim Proyek');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index', ['unusual' => 'resolved']))
            ->assertOk()
            ->assertSee('Traktir Tim Proyek');

        // Halaman detail menampilkan riwayat konfirmasi wajar dan tombol batal resolve
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.show', $outlierTx))
            ->assertOk()
            ->assertSee('Anomali Dikonfirmasi Wajar (Di-resolve)')
            ->assertSee('Acara makan tim akhir tahun')
            ->assertSee('Batalkan Resolve');
    }

    public function test_resolving_category_spike_supports_transaction_scope_and_category_period_scope(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        // Bulan November: Rp 200.000
        $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 200000,
            'transaction_date' => '2026-11-10',
            'description' => 'Belanja November',
        ]);

        // Bulan Desember: 2 transaksi dengan total Rp 700.000 (+250% -> spike)
        $txDec1 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 350000,
            'transaction_date' => '2026-12-05',
            'description' => 'Nasi Pecel, Gorengan dan Kopi',
        ]);

        $txDec2 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->foodCategory->id,
            'amount' => 350000,
            'transaction_date' => '2026-12-11',
            'description' => 'Jamuan Keluarga',
        ]);

        // Halaman daftar transaksi menampilkan tombol resolve pada baris anomali sebelum di-resolve
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Nasi Pecel, Gorengan dan Kopi')
            ->assertSee('data-resolve-payload', false)
            ->assertSee('Bukan Anomali');

        // Resolve hanya transaksi pertama (scope = transaction)
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $txDec1), [
                'anomaly_types' => ['spike'],
                'spike_scope' => 'transaction',
                'reason' => 'Pengeluaran rutin wajar',
            ])
            ->assertOk();

        $this->assertFalse($this->anomalyService->detectAnomaliesForSingleTransaction($txDec1)['is_category_spike']);
        $this->assertTrue($this->anomalyService->detectAnomaliesForSingleTransaction($txDec2)['is_category_spike']);

        // Daftar filter spike tidak lagi menampilkan txDec1, tetapi masih menampilkan txDec2
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.index', ['unusual' => 'spike']))
            ->assertOk()
            ->assertDontSee('Nasi Pecel, Gorengan dan Kopi')
            ->assertSee('Jamuan Keluarga');

        // Resolve seluruh lonjakan kategori periode Desember (category_period)
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.anomalies.resolve-category-spike'), [
                'category_id' => $this->foodCategory->id,
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'reason' => 'Anggaran makan memang lebih tinggi bulan Desember',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertFalse($this->anomalyService->detectAnomaliesForSingleTransaction($txDec2)['is_category_spike']);
        $spaceSummary = $this->anomalyService->detectAnomaliesForSpace($this->space, '2026-12-01', '2026-12-31');
        $this->assertSame(0, $spaceSummary['summary']['spike_count']);
        $this->assertSame(0, $spaceSummary['summary']['total_anomalies']);

        // Laporan Analisis Lanjutan ikut memperlihatkan kondisi normal & jumlah yang ditandai wajar
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get('/reports?tab=advanced&year=2026&month=12')
            ->assertOk()
            ->assertSee('Kondisi Normal')
            ->assertSee('2 ditandai wajar');
    }

    public function test_bulk_resolve_anomalies_and_reopen_restores_detection(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        $tx1 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->techCategory->id,
            'amount' => 450000,
            'transaction_date' => '2026-12-10',
            'description' => 'Pembelian Mouse',
        ]);

        $tx2 = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->techCategory->id,
            'amount' => 450000,
            'transaction_date' => '2026-12-10',
            'description' => 'Pembelian Mouse',
        ]);

        $bulkRes = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.bulk-resolve-anomalies'), [
                'transaction_ids' => [$tx1->id, $tx2->id],
                'anomaly_types' => ['all'],
                'spike_scope' => 'transaction',
                'reason' => 'Beli 2 unit untuk kantor',
            ]);

        $bulkRes->assertOk()
            ->assertJson([
                'success' => true,
                'resolved_transactions_count' => 2,
            ]);

        $afterBulk = $this->anomalyService->detectAnomaliesForSpace($this->space, '2026-12-01', '2026-12-31');
        $this->assertSame(0, $afterBulk['summary']['total_anomalies']);

        // Reopen seluruh resolusi aktif
        $resolutions = TransactionAnomalyResolution::where('space_id', $this->space->id)->active()->get();
        $this->assertNotEmpty($resolutions);

        foreach ($resolutions as $res) {
            $this->actingAs($this->user)
                ->withSession(['active_space_id' => $this->space->id])
                ->postJson(route('transactions.anomaly-resolutions.reopen', $res))
                ->assertOk()
                ->assertJson(['success' => true]);
        }

        $afterReopen = $this->anomalyService->detectAnomaliesForSpace($this->space, '2026-12-01', '2026-12-31');
        $this->assertSame(1, $afterReopen['summary']['duplicate_count']);
        $this->assertSame(1, $afterReopen['summary']['spike_count']);
        $this->assertSame(0, $afterReopen['summary']['resolved_count']);

        $this->assertDatabaseHas('activity_logs', [
            'space_id' => $this->space->id,
            'module' => 'transaction',
            'action' => 'anomaly_reopened',
        ]);
    }

    public function test_authorization_cross_space_isolation_validation_and_xss_escaping(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        // Guest diarahkan ke halaman login
        $txOwned = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->techCategory->id,
            'amount' => 500000,
            'transaction_date' => '2026-12-11',
            'description' => 'Pembelian Keyboard',
        ]);

        $this->post(route('transactions.resolve-anomaly', $txOwned), [
            'anomaly_types' => ['spike'],
        ])->assertRedirect(route('login'));

        // Pengguna dari ruang lain mendapat 404 (isolasi tenant)
        $otherUser = User::factory()->create(['name' => 'Pengguna Lain', 'email' => 'lain@example.com']);
        $otherSpace = Space::create([
            'name' => 'Ruang Lain',
            'type' => 'personal',
            'owner_id' => $otherUser->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $otherSpace->members()->attach($otherUser->id, ['role' => 'owner', 'status' => 'active']);

        $this->actingAs($otherUser)
            ->withSession(['active_space_id' => $otherSpace->id])
            ->postJson(route('transactions.resolve-anomaly', $txOwned), [
                'anomaly_types' => ['spike'],
            ])
            ->assertNotFound();

        // Validasi tipe anomali tidak valid & payload kosong
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $txOwned), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('anomaly_types');

        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $txOwned), [
                'anomaly_types' => ['invalid_type'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('anomaly_types.0');

        // Input reason berisi HTML/XSS wajib di-escape pada view detail
        $xssReason = 'Sah <script>alert("xss")</script>';
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $txOwned), [
                'anomaly_types' => ['spike'],
                'reason' => $xssReason,
            ])
            ->assertOk();

        $resolution = TransactionAnomalyResolution::where('transaction_id', $txOwned->id)->firstOrFail();

        $this->actingAs($otherUser)
            ->withSession(['active_space_id' => $otherSpace->id])
            ->postJson(route('transactions.anomaly-resolutions.reopen', $resolution))
            ->assertNotFound();

        $showContent = $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->get(route('transactions.show', $txOwned))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $showContent);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $showContent);

        // Transaksi berstatus void ditolak untuk di-resolve
        $this->transactionService->voidTransaction($txOwned, $this->user, 'Batal');
        $this->actingAs($this->user)
            ->withSession(['active_space_id' => $this->space->id])
            ->postJson(route('transactions.resolve-anomaly', $txOwned->fresh()), [
                'anomaly_types' => ['all'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transaction');
    }

    public function test_data_clean_service_removes_anomaly_resolutions_when_cleaning_transactions(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        $tx = $this->transactionService->recordExpense($this->space, $this->user, [
            'account_id' => $this->bca->id,
            'category_id' => $this->techCategory->id,
            'amount' => 500000,
            'transaction_date' => '2026-12-11',
            'description' => 'Headset Kantor',
        ]);

        $this->anomalyService->resolveCategorySpike(
            $this->space,
            $this->user,
            $this->techCategory->id,
            '2026-12-01',
            '2026-12-31',
            'Pembelian perangkat kerja'
        );

        $this->assertSame(1, TransactionAnomalyResolution::where('space_id', $this->space->id)->count());

        app(DataCleanService::class)->cleanSpace($this->space, ['transactions' => true]);

        $this->assertSame(0, TransactionAnomalyResolution::where('space_id', $this->space->id)->count());
        $this->assertDatabaseMissing('financial_transactions', ['id' => $tx->id]);
    }
}
