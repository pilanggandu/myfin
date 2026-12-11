<?php

namespace App\Services;

use App\Models\FinancialTransaction;
use App\Models\Space;
use App\Models\TransactionAnomalyResolution;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionAnomalyService
{
    public function __construct(
        protected ?ActivityLogService $activityLog = null
    ) {
        $this->activityLog = $this->activityLog ?? app(ActivityLogService::class);
    }

    /**
     * Ambang batas default deteksi anomali.
     */
    public const OUTLIER_MULTIPLIER_CATEGORY = 3.0;

    public const OUTLIER_STDDEV_MULTIPLIER = 2.5;

    public const OUTLIER_MIN_DIFF_CATEGORY = 100000; // Rp 100.000 selisih minimal dari rata-rata

    public const OUTLIER_MULTIPLIER_GLOBAL = 3.5;

    public const OUTLIER_MIN_DIFF_GLOBAL = 250000; // Rp 250.000 selisih minimal pengeluaran global

    public const SPIKE_MIN_PERCENTAGE = 50.0; // Kenaikan minimal 50%

    public const SPIKE_MIN_DIFF_AMOUNT = 200000; // Kenaikan nominal minimal Rp 200.000

    public const SPIKE_NEW_CATEGORY_MIN_AMOUNT = 300000; // Kategori baru tanpa histori minimal Rp 300.000

    public const DUPLICATE_MAX_DAYS_DIFF = 1; // Maksimal selisih 1 hari

    /**
     * Dapatkan ringkasan seluruh anomali untuk suatu ruang pada periode tertentu.
     *
     * @return array<string, mixed>
     */
    public function detectAnomaliesForSpace(
        Space $space,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $accountId = null
    ): array {
        $timezone = $space->timezone ?: 'Asia/Jakarta';
        $now = $space->now();

        if (! $startDate || ! $endDate) {
            $startDate = $now->copy()->startOfMonth()->toDateString();
            $endDate = $now->copy()->endOfMonth()->toDateString();
        }

        $resolutions = $this->loadActiveResolutions($space);
        $categoryStats = $this->buildCategoryBaselines($space);
        $globalStats = $this->buildGlobalBaselines($space);
        $spikes = $this->detectCategorySpikes($space, $startDate, $endDate, $accountId, true, $resolutions);
        $spikedCategoryIds = collect($spikes)->pluck('category_id')->all();

        // Ambil transaksi dalam periode untuk pemeriksaan anomali
        $periodTransactions = $this->getPeriodTransactionsQuery($space->id, $startDate, $endDate, $accountId)
            ->with(['category', 'entries.account', 'member'])
            ->get();

        $duplicates = $this->detectDuplicatesInSpace($space, $startDate, $endDate, $accountId, $resolutions);
        $outliers = $this->detectOutliersInCollection($periodTransactions, $categoryStats, $globalStats, $resolutions);

        $flaggedMap = [];

        // Petakan transaksi duplikat
        foreach ($duplicates as $dupGroup) {
            foreach ($dupGroup['transactions'] as $tx) {
                $otherIds = collect($dupGroup['transactions'])
                    ->pluck('id')
                    ->reject(fn ($id) => $id === $tx->id)
                    ->values()
                    ->all();

                if (! isset($flaggedMap[$tx->id])) {
                    $flaggedMap[$tx->id] = $this->emptyFlagPayload($tx);
                }

                $flaggedMap[$tx->id]['is_duplicate'] = true;
                $flaggedMap[$tx->id]['duplicate_with'] = array_values(array_unique(array_merge($flaggedMap[$tx->id]['duplicate_with'], $otherIds)));
                $flaggedMap[$tx->id]['duplicate_reason'] = $dupGroup['reason'];
                $flaggedMap[$tx->id]['badges'][] = [
                    'type' => 'duplicate',
                    'label' => 'Potensi Ganda',
                    'title' => 'Nominal sama persis dengan Transaksi #'.implode(', #', $otherIds),
                    'tone' => 'danger',
                ];
            }
        }

        // Petakan transaksi outlier
        foreach ($outliers as $outlierItem) {
            $tx = $outlierItem['transaction'];
            if (! isset($flaggedMap[$tx->id])) {
                $flaggedMap[$tx->id] = $this->emptyFlagPayload($tx);
            }

            $flaggedMap[$tx->id]['is_outlier'] = true;
            $flaggedMap[$tx->id]['outlier_data'] = $outlierItem;
            $flaggedMap[$tx->id]['badges'][] = [
                'type' => 'outlier',
                'label' => 'Nominal Ekstrem',
                'title' => $outlierItem['reason'],
                'tone' => 'warning',
            ];
        }

        // Petakan transaksi yang masuk ke dalam kategori dengan lonjakan tajam
        $activeSpikeTxCountByCategory = [];
        $spikeTxIds = [];

        foreach ($periodTransactions as $tx) {
            if ($tx->isExpense() && $tx->category_id && in_array($tx->category_id, $spikedCategoryIds, true)) {
                if (in_array($tx->id, $resolutions['resolved_spike_tx_ids'], true)) {
                    continue;
                }

                $spikeInfo = collect($spikes)->firstWhere('category_id', $tx->category_id);

                if (! isset($flaggedMap[$tx->id])) {
                    $flaggedMap[$tx->id] = $this->emptyFlagPayload($tx);
                }

                $flaggedMap[$tx->id]['is_category_spike'] = true;
                $flaggedMap[$tx->id]['spike_data'] = $spikeInfo;
                $flaggedMap[$tx->id]['badges'][] = [
                    'type' => 'spike',
                    'label' => 'Lonjakan Kategori',
                    'title' => $spikeInfo['reason'] ?? 'Pengeluaran kategori melonjak tajam periode ini',
                    'tone' => 'info',
                ];

                $spikeTxIds[] = $tx->id;
                $activeSpikeTxCountByCategory[$tx->category_id] = ($activeSpikeTxCountByCategory[$tx->category_id] ?? 0) + 1;
            }
        }

        // Hapus kategori lonjakan apabila seluruh transaksi periodenya sudah di-resolve
        $spikes = array_values(array_filter(
            $spikes,
            fn (array $spike): bool => ($activeSpikeTxCountByCategory[(int) $spike['category_id']] ?? 0) > 0
        ));
        $spikedCategoryIds = collect($spikes)->pluck('category_id')->all();

        $allFlaggedIds = array_keys($flaggedMap);
        $resolvedTransactionIds = $this->collectResolvedTransactionIds($space, $resolutions);

        return [
            'period_start' => $startDate,
            'period_end' => $endDate,
            'summary' => [
                'total_anomalies' => count($allFlaggedIds),
                'duplicate_count' => count($duplicates),
                'outlier_count' => count($outliers),
                'spike_count' => count($spikes),
                'resolved_count' => $resolutions['count'],
            ],
            'duplicates' => $duplicates,
            'outliers' => $outliers,
            'spikes' => $spikes,
            'flagged_transaction_ids' => $flaggedMap,
            'all_flagged_ids' => $allFlaggedIds,
            'duplicate_ids' => collect($duplicates)->flatMap(fn ($d) => collect($d['transactions'])->pluck('id'))->unique()->values()->all(),
            'outlier_ids' => collect($outliers)->pluck('transaction.id')->unique()->values()->all(),
            'spike_ids' => array_values(array_unique($spikeTxIds)),
            'spiked_category_ids' => $spikedCategoryIds,
            'resolved_spike_tx_ids' => $resolutions['resolved_spike_tx_ids'],
            'resolved_transaction_ids' => $resolvedTransactionIds,
            'active_category_spike_resolutions' => $resolutions['resolved_category_spikes']->values(),
        ];
    }

    /**
     * Deteksi anomali untuk daftar transaksi spesifik (misal pada halaman pagination transactions.index).
     *
     * @param  Collection<int, FinancialTransaction>|iterable  $transactions
     * @return array<int, array<string, mixed>>
     */
    public function detectForTransactions(
        Space $space,
        iterable $transactions,
        ?string $referenceDate = null,
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): array {
        $items = $transactions instanceof Paginator
            || $transactions instanceof AbstractPaginator
            ? $transactions->items()
            : $transactions;

        $txCollection = $items instanceof Collection ? $items : collect($items);
        if ($txCollection->isEmpty()) {
            return [];
        }

        $resolutions = $this->loadActiveResolutions($space);
        $categoryStats = $this->buildCategoryBaselines($space);
        $globalStats = $this->buildGlobalBaselines($space);

        // Tentukan rentang tanggal dari transaksi yang ada untuk lonjakan kategori
        if ($periodStart && $periodEnd) {
            $startDate = $periodStart;
            $endDate = $periodEnd;
        } else {
            $minDate = $txCollection->min('transaction_date');
            $maxDate = $txCollection->max('transaction_date');
            $startDate = $minDate ? Carbon::parse($minDate)->startOfMonth()->toDateString() : null;
            $endDate = $maxDate ? Carbon::parse($maxDate)->endOfMonth()->toDateString() : null;
        }

        $spikes = $startDate && $endDate
            ? $this->detectCategorySpikes($space, $startDate, $endDate, null, false, $resolutions)
            : [];
        $spikedCategoryMap = collect($spikes)->keyBy('category_id');

        $result = [];

        foreach ($txCollection as $tx) {
            if (! $tx instanceof FinancialTransaction) {
                continue;
            }

            $flags = $this->emptyFlagPayload($tx);

            if ($tx->isVoid()) {
                $result[$tx->id] = $flags;

                continue;
            }

            // 1. Cek Potensi Ganda
            $potentialDuplicates = $this->findDuplicatesForSingleTransaction($space, $tx, $resolutions);
            if ($potentialDuplicates->isNotEmpty()) {
                $otherIds = $potentialDuplicates->pluck('id')->all();
                $flags['is_duplicate'] = true;
                $flags['duplicate_with'] = $otherIds;
                $flags['duplicate_reason'] = 'Memiliki kesamaan nominal Rp '.number_format($tx->totalAmount(), 0, ',', '.').' dengan Transaksi #'.implode(', #', $otherIds);
                $flags['badges'][] = [
                    'type' => 'duplicate',
                    'label' => 'Potensi Ganda',
                    'title' => 'Berpotensi ganda dengan Transaksi #'.implode(', #', $otherIds),
                    'tone' => 'danger',
                ];
            }

            // 2. Cek Nominal Ekstrem (Outlier)
            if (! in_array($tx->id, $resolutions['resolved_outlier_tx_ids'], true)) {
                $outlierData = $this->evaluateTransactionOutlier($tx, $categoryStats, $globalStats);
                if ($outlierData !== null) {
                    $flags['is_outlier'] = true;
                    $flags['outlier_data'] = $outlierData;
                    $flags['badges'][] = [
                        'type' => 'outlier',
                        'label' => 'Nominal Ekstrem',
                        'title' => $outlierData['reason'],
                        'tone' => 'warning',
                    ];
                }
            }

            // 3. Cek Lonjakan Kategori
            $txDateStr = $tx->transaction_date ? $tx->transaction_date->toDateString() : null;
            $isSpikeDismissedForTx = in_array($tx->id, $resolutions['resolved_spike_tx_ids'], true)
                || ($tx->category_id && $txDateStr && $this->isCategorySpikeResolvedForDate(
                    (int) $tx->category_id,
                    $txDateStr,
                    $resolutions['resolved_category_spikes']
                ));

            if (
                ! $isSpikeDismissedForTx
                && $tx->isExpense()
                && $tx->category_id
                && $spikedCategoryMap->has($tx->category_id)
            ) {
                $spikeInfo = $spikedCategoryMap->get($tx->category_id);
                $flags['is_category_spike'] = true;
                $flags['spike_data'] = $spikeInfo;
                $flags['badges'][] = [
                    'type' => 'spike',
                    'label' => 'Lonjakan Kategori',
                    'title' => $spikeInfo['reason'] ?? 'Pengeluaran kategori melonjak tajam periode ini',
                    'tone' => 'info',
                ];
            }

            $flags['has_anomaly'] = $flags['is_duplicate'] || $flags['is_outlier'] || $flags['is_category_spike'];
            $result[$tx->id] = $flags;
        }

        return $result;
    }

    /**
     * Periksa rincian anomali lengkap untuk 1 transaksi spesifik (untuk transactions.show).
     *
     * @return array<string, mixed>
     */
    public function detectAnomaliesForSingleTransaction(
        FinancialTransaction $transaction,
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): array {
        $space = $transaction->space;
        if (! $space) {
            return $this->emptyFlagPayload($transaction);
        }

        $resolutions = $this->loadActiveResolutions($space);
        $categoryStats = $this->buildCategoryBaselines($space);
        $globalStats = $this->buildGlobalBaselines($space);

        $payload = $this->emptyFlagPayload($transaction);

        if ($transaction->isVoid()) {
            return $payload;
        }

        // 1. Cek Transaksi Berpotensi Ganda
        $matchingDuplicates = $this->findDuplicatesForSingleTransaction($space, $transaction, $resolutions);
        if ($matchingDuplicates->isNotEmpty()) {
            $payload['is_duplicate'] = true;
            $payload['duplicate_transactions'] = $matchingDuplicates;
            $payload['duplicate_with'] = $matchingDuplicates->pluck('id')->all();
            $payload['duplicate_reason'] = 'Ditemukan '.$matchingDuplicates->count().' transaksi lain dengan nominal identik (Rp '.number_format($transaction->totalAmount(), 0, ',', '.').') dan rincian serupa di tanggal berdekatan.';
            $payload['badges'][] = [
                'type' => 'duplicate',
                'label' => 'Potensi Ganda',
                'title' => $payload['duplicate_reason'],
                'tone' => 'danger',
            ];
        }

        // 2. Cek Nominal Ekstrem (Outlier)
        if (! in_array($transaction->id, $resolutions['resolved_outlier_tx_ids'], true)) {
            $outlierData = $this->evaluateTransactionOutlier($transaction, $categoryStats, $globalStats);
            if ($outlierData !== null) {
                $payload['is_outlier'] = true;
                $payload['outlier_data'] = $outlierData;
                $payload['badges'][] = [
                    'type' => 'outlier',
                    'label' => 'Nominal Ekstrem',
                    'title' => $outlierData['reason'],
                    'tone' => 'warning',
                ];
            }
        }

        // 3. Cek Lonjakan Pengeluaran Kategori
        if (
            $transaction->isExpense()
            && $transaction->category_id
            && ! in_array($transaction->id, $resolutions['resolved_spike_tx_ids'], true)
        ) {
            $txDate = $transaction->transaction_date ? Carbon::parse($transaction->transaction_date) : $space->now();
            $startOfPeriod = $periodStart ?: $txDate->copy()->startOfMonth()->toDateString();
            $endOfPeriod = $periodEnd ?: $txDate->copy()->endOfMonth()->toDateString();

            $spikes = $this->detectCategorySpikes($space, $startOfPeriod, $endOfPeriod, null, true, $resolutions);
            $matchingSpike = collect($spikes)->firstWhere('category_id', $transaction->category_id);

            if ($matchingSpike !== null) {
                $payload['is_category_spike'] = true;
                $payload['spike_data'] = $matchingSpike;
                $payload['badges'][] = [
                    'type' => 'spike',
                    'label' => 'Lonjakan Kategori',
                    'title' => $matchingSpike['reason'],
                    'tone' => 'info',
                ];
            }
        }

        $payload['has_anomaly'] = $payload['is_duplicate'] || $payload['is_outlier'] || $payload['is_category_spike'];

        return $payload;
    }

    /**
     * Dapatkan daftar kategori dengan lonjakan pengeluaran tajam pada periode tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function detectCategorySpikes(
        Space $space,
        string $startDate,
        string $endDate,
        ?int $accountId = null,
        bool $applyResolutions = true,
        ?array $resolutions = null
    ): array {
        $timezone = $space->timezone ?: 'Asia/Jakarta';
        $startCarbon = Carbon::parse($startDate, $timezone)->startOfDay();
        $endCarbon = Carbon::parse($endDate, $timezone)->endOfDay();

        $resolvedCategorySpikes = collect();
        if ($applyResolutions) {
            $loaded = $resolutions ?? $this->loadActiveResolutions($space);
            $resolvedCategorySpikes = $loaded['resolved_category_spikes'];
        }

        // Hitung periode pembanding (bulan sebelumnya atau periode berdurasi sama)
        $spanDays = (int) $startCarbon->diffInDays($endCarbon) + 1;
        $prevEnd = $startCarbon->copy()->subDay()->endOfDay();
        $prevStart = $prevEnd->copy()->subDays($spanDays - 1)->startOfDay();
        $prevLabel = $prevStart->translatedFormat('d M Y').' - '.$prevEnd->translatedFormat('d M Y');

        $currentCatTotals = $this->getCategoryExpenseTotals($space->id, $startCarbon->toDateString(), $endCarbon->toDateString(), $accountId);
        $prevCatTotals = $this->getCategoryExpenseTotals($space->id, $prevStart->toDateString(), $prevEnd->toDateString(), $accountId);

        $prevMap = $prevCatTotals->keyBy('id');
        $spikes = [];

        foreach ($currentCatTotals as $curr) {
            $catId = (int) $curr->id;
            if (
                $applyResolutions
                && $this->isCategorySpikeResolvedForPeriod(
                    $catId,
                    $startCarbon->toDateString(),
                    $endCarbon->toDateString(),
                    $resolvedCategorySpikes
                )
            ) {
                continue;
            }
            $currAmount = (int) $curr->amount;
            $prev = $prevMap->get($catId);
            $prevAmount = $prev ? (int) $prev->amount : 0;
            $diffAmount = $currAmount - $prevAmount;

            if ($diffAmount <= 0) {
                continue;
            }

            $diffPct = $prevAmount > 0 ? round(($diffAmount / $prevAmount) * 100, 1) : null;

            $isSpike = false;
            $reason = '';

            if ($prevAmount > 0) {
                if ($diffPct >= self::SPIKE_MIN_PERCENTAGE && $diffAmount >= self::SPIKE_MIN_DIFF_AMOUNT) {
                    $isSpike = true;
                    $reason = "Pengeluaran kategori {$curr->name} melonjak +{$diffPct}% (naik Rp ".number_format($diffAmount, 0, ',', '.').") dibanding periode sebelumnya ({$prevLabel}).";
                }
            } else {
                if ($currAmount >= self::SPIKE_NEW_CATEGORY_MIN_AMOUNT) {
                    $isSpike = true;
                    $reason = "Pengeluaran kategori baru {$curr->name} mencapai Rp ".number_format($currAmount, 0, ',', '.').' tanpa histori belanja pada periode sebelumnya.';
                }
            }

            if ($isSpike) {
                $spikes[] = [
                    'category_id' => $catId,
                    'category_name' => $curr->name,
                    'current_amount' => $currAmount,
                    'prev_amount' => $prevAmount,
                    'diff_amount' => $diffAmount,
                    'diff_pct' => $diffPct,
                    'tx_count' => (int) $curr->count,
                    'reason' => $reason,
                ];
            }
        }

        // Urutkan lonjakan dari selisih kenaikan terbesar
        usort($spikes, fn ($a, $b) => $b['diff_amount'] <=> $a['diff_amount']);

        return $spikes;
    }

    /**
     * Bangun data baseline statistik pengeluaran per kategori di ruang aktif.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildCategoryBaselines(Space $space): array
    {
        // Ambil transaksi posted 180 hari terakhir untuk baseline yang relevan
        $sinceDate = $space->now()->subDays(180)->toDateString();

        $rows = DB::table('financial_transactions')
            ->join('transaction_entries', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->where('financial_transactions.space_id', $space->id)
            ->where('financial_transactions.status', 'posted')
            ->where('financial_transactions.type', 'expense')
            ->whereNotNull('financial_transactions.category_id')
            ->whereDate('financial_transactions.transaction_date', '>=', $sinceDate)
            ->where('transaction_entries.amount_signed', '<', 0)
            ->groupBy('financial_transactions.id', 'financial_transactions.category_id')
            ->select(
                'financial_transactions.category_id',
                DB::raw('ABS(SUM(transaction_entries.amount_signed)) as amount')
            )
            ->get();

        $byCategory = $rows->groupBy('category_id');
        $baselines = [];

        foreach ($byCategory as $catId => $catRows) {
            $amounts = $catRows->pluck('amount')->map(fn ($val) => (float) $val);
            $count = $amounts->count();

            if ($count === 0) {
                continue;
            }

            $mean = $amounts->avg();
            $variance = $count > 1
                ? $amounts->map(fn ($x) => pow($x - $mean, 2))->sum() / ($count - 1)
                : 0.0;
            $stddev = sqrt($variance);

            $baselines[(int) $catId] = [
                'count' => $count,
                'mean' => (float) $mean,
                'stddev' => (float) $stddev,
                'max' => (float) $amounts->max(),
                'min' => (float) $amounts->min(),
            ];
        }

        return $baselines;
    }

    /**
     * Bangun data baseline statistik global per jenis transaksi di ruang aktif.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function buildGlobalBaselines(Space $space): array
    {
        $sinceDate = $space->now()->subDays(180)->toDateString();

        $rows = DB::table('financial_transactions')
            ->join('transaction_entries', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->where('financial_transactions.space_id', $space->id)
            ->where('financial_transactions.status', 'posted')
            ->whereDate('financial_transactions.transaction_date', '>=', $sinceDate)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereIn('financial_transactions.type', ['expense', 'credit_payment'])
                        ->where('transaction_entries.amount_signed', '<', 0);
                })->orWhere(function ($sub) {
                    $sub->whereIn('financial_transactions.type', ['income', 'transfer'])
                        ->where('transaction_entries.amount_signed', '>', 0);
                });
            })
            ->groupBy('financial_transactions.id', 'financial_transactions.type')
            ->select(
                'financial_transactions.type',
                DB::raw('ABS(SUM(transaction_entries.amount_signed)) as amount')
            )
            ->get();

        $byType = $rows->groupBy('type');
        $baselines = [];

        foreach ($byType as $type => $typeRows) {
            $amounts = $typeRows->pluck('amount')->map(fn ($val) => (float) $val);
            $count = $amounts->count();

            if ($count === 0) {
                continue;
            }

            $mean = $amounts->avg();
            $variance = $count > 1
                ? $amounts->map(fn ($x) => pow($x - $mean, 2))->sum() / ($count - 1)
                : 0.0;
            $stddev = sqrt($variance);

            $baselines[$type] = [
                'count' => $count,
                'mean' => (float) $mean,
                'stddev' => (float) $stddev,
            ];
        }

        return $baselines;
    }

    /**
     * Evaluasi apakah satu transaksi merupakan outlier nominal.
     *
     * @return array<string, mixed>|null
     */
    protected function evaluateTransactionOutlier(
        FinancialTransaction $tx,
        array $categoryStats,
        array $globalStats
    ): ?array {
        $amount = (float) $tx->totalAmount();
        if ($amount <= 0) {
            return null;
        }

        // Cek baseline kategori jika bertipe expense dan memiliki kategori
        if ($tx->isExpense() && $tx->category_id && isset($categoryStats[$tx->category_id])) {
            $catStat = $categoryStats[$tx->category_id];

            // Kategori memiliki minimal 3 transaksi historis
            if ($catStat['count'] >= 3) {
                $mean = $catStat['mean'];
                $stddev = $catStat['stddev'];
                $diff = $amount - $mean;

                $thresholdStd = $stddev > 0 ? ($mean + (self::OUTLIER_STDDEV_MULTIPLIER * $stddev)) : ($mean * self::OUTLIER_MULTIPLIER_CATEGORY);
                $thresholdMultiplier = $mean * self::OUTLIER_MULTIPLIER_CATEGORY;
                $isThresholdMet = ($amount >= $thresholdStd || $amount >= $thresholdMultiplier);

                if ($isThresholdMet && $diff >= self::OUTLIER_MIN_DIFF_CATEGORY) {
                    $multiplier = round($amount / max(1.0, $mean), 1);
                    $categoryName = $tx->category?->name ?? 'Kategori';

                    return [
                        'type' => 'category',
                        'scope' => 'category',
                        'transaction' => $tx,
                        'amount' => (int) $amount,
                        'baseline_avg' => (int) round($mean),
                        'multiplier' => $multiplier,
                        'diff_amount' => (int) round($diff),
                        'category_name' => $categoryName,
                        'reason' => 'Nominal Rp '.number_format($amount, 0, ',', '.')." adalah {$multiplier}x di atas rata-rata kebiasaan kategori {$categoryName} (rata-rata: Rp ".number_format($mean, 0, ',', '.').').',
                    ];
                }

                // Jika kategori sudah dicek dan tidak anomali terhadap kategorinya, jangan fallback global
                return null;
            }
        }

        // Fallback ke baseline global ruang
        $type = $tx->type;
        if (isset($globalStats[$type])) {
            $global = $globalStats[$type];
            if ($global['count'] >= 5) {
                $mean = $global['mean'];
                $stddev = $global['stddev'];
                $diff = $amount - $mean;

                $thresholdStd = $stddev > 0 ? ($mean + (self::OUTLIER_STDDEV_MULTIPLIER * $stddev)) : ($mean * self::OUTLIER_MULTIPLIER_GLOBAL);
                $thresholdMultiplier = $mean * self::OUTLIER_MULTIPLIER_GLOBAL;
                $isThresholdMet = ($amount >= $thresholdStd || $amount >= $thresholdMultiplier);

                if ($isThresholdMet && $diff >= self::OUTLIER_MIN_DIFF_GLOBAL) {
                    $multiplier = round($amount / max(1.0, $mean), 1);
                    $typeName = match ($type) {
                        'expense' => 'pengeluaran',
                        'income' => 'pemasukan',
                        'transfer' => 'transfer',
                        default => 'transaksi',
                    };

                    return [
                        'type' => 'global',
                        'scope' => 'global',
                        'transaction' => $tx,
                        'amount' => (int) $amount,
                        'baseline_avg' => (int) round($mean),
                        'multiplier' => $multiplier,
                        'diff_amount' => (int) round($diff),
                        'category_name' => $tx->category?->name,
                        'reason' => 'Nominal Rp '.number_format($amount, 0, ',', '.')." adalah {$multiplier}x di atas rata-rata {$typeName} ruang (rata-rata: Rp ".number_format($mean, 0, ',', '.').').',
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Cari transaksi duplikat potensial untuk 1 transaksi spesifik.
     *
     * @param  array<string, mixed>|null  $resolutions
     * @return Collection<int, FinancialTransaction>
     */
    protected function findDuplicatesForSingleTransaction(Space $space, FinancialTransaction $tx, ?array $resolutions = null): Collection
    {
        $amount = $tx->totalAmount();
        if ($amount <= 0) {
            return collect();
        }

        $activeResolutions = $resolutions ?? $this->loadActiveResolutions($space);

        $txDate = Carbon::parse($tx->transaction_date);
        $minDate = $txDate->copy()->subDays(self::DUPLICATE_MAX_DAYS_DIFF)->toDateString();
        $maxDate = $txDate->copy()->addDays(self::DUPLICATE_MAX_DAYS_DIFF)->toDateString();

        $candidates = FinancialTransaction::query()
            ->where('space_id', $space->id)
            ->where('status', 'posted')
            ->where('type', $tx->type)
            ->where('id', '!=', $tx->id)
            ->whereBetween('transaction_date', [$minDate, $maxDate])
            ->with(['entries.account', 'category'])
            ->get();

        $sourceAccountId = $tx->sourceAccount()?->id;
        $destAccountId = $tx->destinationAccount()?->id;
        $normalizedDesc = strtolower(trim((string) $tx->description));

        return $candidates->filter(function (FinancialTransaction $c) use (
            $amount,
            $sourceAccountId,
            $destAccountId,
            $normalizedDesc,
            $tx,
            $activeResolutions
        ): bool {
            if ($this->isDuplicatePairDismissed($tx->id, $c->id, $activeResolutions)) {
                return false;
            }

            if ($c->totalAmount() !== $amount) {
                return false;
            }

            // Minimal 1 sinyal kesamaan pendukung:
            // Sinyal A: Akun sumber sama
            if ($sourceAccountId && $c->sourceAccount()?->id === $sourceAccountId) {
                return true;
            }

            // Sinyal B: Akun tujuan sama (misal pada income/transfer)
            if ($destAccountId && $c->destinationAccount()?->id === $destAccountId) {
                return true;
            }

            // Sinyal C: Kategori sama
            if ($tx->category_id && $c->category_id === $tx->category_id) {
                return true;
            }

            // Sinyal D: Keterangan identik atau mirip
            $candDesc = strtolower(trim((string) $c->description));
            if ($normalizedDesc !== '' && $normalizedDesc === $candDesc) {
                return true;
            }

            // Sinyal E: Tanggal sama persis
            if ($c->transaction_date?->toDateString() === $tx->transaction_date?->toDateString()) {
                return true;
            }

            return false;
        })->values();
    }

    /**
     * Deteksi kelompok transaksi duplikat di seluruh ruang.
     *
     * @param  array<string, mixed>|null  $resolutions
     * @return array<int, array<string, mixed>>
     */
    protected function detectDuplicatesInSpace(
        Space $space,
        string $startDate,
        string $endDate,
        ?int $accountId = null,
        ?array $resolutions = null
    ): array {
        $activeResolutions = $resolutions ?? $this->loadActiveResolutions($space);
        // Ambil transaksi posted dengan rentang melebar 1 hari ke sebelum dan sesudah untuk mendeteksi batas tanggal
        $windowStart = Carbon::parse($startDate)->subDays(self::DUPLICATE_MAX_DAYS_DIFF)->toDateString();
        $windowEnd = Carbon::parse($endDate)->addDays(self::DUPLICATE_MAX_DAYS_DIFF)->toDateString();

        $transactions = $this->getPeriodTransactionsQuery($space->id, $windowStart, $windowEnd, $accountId)
            ->with(['category', 'entries.account', 'member'])
            ->get();

        // Kelompokkan berdasarkan jenis transaksi dan nominal
        $byTypeAndAmount = $transactions->groupBy(function (FinancialTransaction $tx) {
            return $tx->type.'_'.$tx->totalAmount();
        });

        $duplicateGroups = [];
        $handledPairs = [];

        foreach ($byTypeAndAmount as $groupKey => $group) {
            if ($group->count() < 2) {
                continue;
            }

            $count = $group->count();
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $t1 = $group[$i];
                    $t2 = $group[$j];

                    $pairKey = min($t1->id, $t2->id).'_'.max($t1->id, $t2->id);
                    if (isset($handledPairs[$pairKey]) || $this->isDuplicatePairDismissed($t1->id, $t2->id, $activeResolutions)) {
                        continue;
                    }

                    $daysDiff = abs(Carbon::parse($t1->transaction_date)->diffInDays(Carbon::parse($t2->transaction_date)));
                    if ($daysDiff > self::DUPLICATE_MAX_DAYS_DIFF) {
                        continue;
                    }

                    // Periksa sinyal pendukung kesamaan
                    $isDuplicate = false;
                    $reasons = [];

                    $sameDate = $t1->transaction_date?->toDateString() === $t2->transaction_date?->toDateString();
                    if ($sameDate) {
                        $reasons[] = 'tanggal yang sama ('.$t1->transaction_date->format('d M Y').')';
                    } else {
                        $reasons[] = 'tanggal berdekatan ('.$t1->transaction_date->format('d M').' & '.$t2->transaction_date->format('d M').')';
                    }

                    $s1 = $t1->sourceAccount()?->id;
                    $s2 = $t2->sourceAccount()?->id;
                    if ($s1 && $s2 && $s1 === $s2) {
                        $isDuplicate = true;
                        $reasons[] = 'rekening yang sama ('.$t1->sourceAccount()->name.')';
                    }

                    if ($t1->category_id && $t1->category_id === $t2->category_id) {
                        $isDuplicate = true;
                        $reasons[] = 'kategori yang sama ('.$t1->category?->name.')';
                    }

                    $d1 = strtolower(trim((string) $t1->description));
                    $d2 = strtolower(trim((string) $t2->description));
                    if ($d1 !== '' && $d1 === $d2) {
                        $isDuplicate = true;
                        $reasons[] = 'keterangan serupa ("'.$t1->description.'")';
                    }

                    // Jika tanggal sama persis dan nominal sama, otomatis terindikasi
                    if ($sameDate) {
                        $isDuplicate = true;
                    }

                    if ($isDuplicate) {
                        $handledPairs[$pairKey] = true;
                        $amount = $t1->totalAmount();

                        $duplicateGroups[] = [
                            'amount' => $amount,
                            'transactions' => [$t1, $t2],
                            'reason' => 'Nominal sama persis Rp '.number_format($amount, 0, ',', '.').' dengan '.implode(', ', $reasons).'.',
                        ];
                    }
                }
            }
        }

        return $duplicateGroups;
    }

    /**
     * Deteksi outlier pada koleksi transaksi.
     *
     * @param  Collection<int, FinancialTransaction>  $transactions
     * @param  array<string, mixed>|null  $resolutions
     * @return array<int, array<string, mixed>>
     */
    protected function detectOutliersInCollection(
        Collection $transactions,
        array $categoryStats,
        array $globalStats,
        ?array $resolutions = null
    ): array {
        $outliers = [];
        $resolvedOutlierIds = $resolutions['resolved_outlier_tx_ids'] ?? [];

        foreach ($transactions as $tx) {
            if ($tx->isVoid() || in_array($tx->id, $resolvedOutlierIds, true)) {
                continue;
            }

            $outlierData = $this->evaluateTransactionOutlier($tx, $categoryStats, $globalStats);
            if ($outlierData !== null) {
                $outliers[] = $outlierData;
            }
        }

        // Urutkan outlier dari rasio multiplier terbesar
        usort($outliers, fn ($a, $b) => $b['multiplier'] <=> $a['multiplier']);

        return $outliers;
    }

    /**
     * Kueri dasar transaksi dalam periode.
     */
    protected function getPeriodTransactionsQuery(int $spaceId, string $startDate, string $endDate, ?int $accountId = null): Builder
    {
        $query = FinancialTransaction::query()
            ->where('space_id', $spaceId)
            ->where('status', 'posted')
            ->whereBetween('transaction_date', [$startDate, $endDate]);

        if ($accountId !== null) {
            $query->whereHas('entries', function ($q) use ($accountId) {
                $q->where('account_id', $accountId);
            });
        }

        return $query;
    }

    /**
     * Hitung total pengeluaran per kategori dalam periode.
     *
     * @return Collection<int, object>
     */
    protected function getCategoryExpenseTotals(int $spaceId, string $startDate, string $endDate, ?int $accountId = null): Collection
    {
        $query = DB::table('financial_transactions')
            ->join('categories', 'financial_transactions.category_id', '=', 'categories.id')
            ->join('transaction_entries', 'financial_transactions.id', '=', 'transaction_entries.transaction_id')
            ->where('financial_transactions.space_id', $spaceId)
            ->where('financial_transactions.status', 'posted')
            ->where('financial_transactions.type', 'expense')
            ->whereBetween('financial_transactions.transaction_date', [$startDate, $endDate])
            ->where('transaction_entries.amount_signed', '<', 0);

        if ($accountId !== null) {
            $query->where('transaction_entries.account_id', $accountId);
        }

        return $query->select(
            'categories.id',
            'categories.name',
            DB::raw('ABS(SUM(transaction_entries.amount_signed)) as amount'),
            DB::raw('COUNT(DISTINCT financial_transactions.id) as count')
        )
            ->groupBy('categories.id', 'categories.name')
            ->get();
    }

    /**
     * Struktur payload anomali kosong standar untuk 1 transaksi.
     *
     * @return array<string, mixed>
     */
    protected function emptyFlagPayload(FinancialTransaction|int $tx): array
    {
        $id = $tx instanceof FinancialTransaction ? $tx->id : (int) $tx;

        return [
            'transaction_id' => $id,
            'has_anomaly' => false,
            'is_outlier' => false,
            'is_duplicate' => false,
            'is_category_spike' => false,
            'duplicate_with' => [],
            'duplicate_reason' => null,
            'outlier_data' => null,
            'spike_data' => null,
            'badges' => [],
        ];
    }

    /**
     * Tandai satu atau beberapa tipe anomali pada transaksi sebagai bukan anomali (resolved).
     *
     * @param  list<string>  $types
     * @param  list<int>|null  $peerTransactionIds
     * @return Collection<int, TransactionAnomalyResolution>
     */
    public function resolveTransactionAnomaly(
        FinancialTransaction $transaction,
        User $actor,
        array $types,
        string $spikeScope = TransactionAnomalyResolution::SCOPE_TRANSACTION,
        ?string $periodStart = null,
        ?string $periodEnd = null,
        ?string $reason = null,
        ?array $peerTransactionIds = null,
    ): Collection {
        if ($transaction->isVoid()) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi berstatus void tidak memiliki deteksi anomali.',
            ]);
        }

        $space = $transaction->space;
        $requestedTypes = $this->normalizeRequestedTypes($types);
        $cleanReason = $this->sanitizeReason($reason);

        $transaction->loadMissing(['category', 'entries.account']);
        $currentAnomaly = $this->detectAnomaliesForSingleTransaction($transaction, $periodStart, $periodEnd);

        $saved = DB::transaction(function () use (
            $space,
            $transaction,
            $actor,
            $requestedTypes,
            $currentAnomaly,
            $spikeScope,
            $periodStart,
            $periodEnd,
            $cleanReason,
            $peerTransactionIds
        ): Collection {
            $clearedDuplicatePairs = [];
            $resolvedCategoryPeriodKeys = [];

            return $this->applyResolutionsForSingleTransaction(
                $space,
                $transaction,
                $actor,
                $currentAnomaly,
                $requestedTypes,
                $spikeScope,
                $periodStart,
                $periodEnd,
                $cleanReason,
                $peerTransactionIds,
                $clearedDuplicatePairs,
                $resolvedCategoryPeriodKeys
            )['saved'];
        });

        if ($saved->isEmpty()) {
            throw ValidationException::withMessages([
                'anomaly_types' => 'Tidak ada anomali aktif yang cocok pada transaksi ini untuk ditandai selesai.',
            ]);
        }

        $typeLabels = $saved->map(fn (TransactionAnomalyResolution $res): string => $res->typeLabel())->unique()->implode(', ');
        $reasonSuffix = $cleanReason !== null ? " (Alasan: {$cleanReason})" : '';

        $this->activityLog->log(
            module: 'transaction',
            action: 'anomaly_resolved',
            description: "Menandai bukan anomali [{$typeLabels}] pada transaksi #{$transaction->id} '{$transaction->description}'{$reasonSuffix}",
            space: $space,
            actor: $actor,
            subject: $transaction,
            subjectLabel: "#{$transaction->id} {$transaction->description}",
            properties: [
                'types' => $saved->pluck('anomaly_type')->unique()->values()->all(),
                'spike_scope' => $spikeScope,
                'reason' => $cleanReason,
            ],
        );

        return $saved;
    }

    /**
     * Tandai lonjakan pengeluaran suatu kategori pada periode tertentu sebagai wajar (bukan anomali).
     */
    public function resolveCategorySpike(
        Space $space,
        User $actor,
        int $categoryId,
        string $periodStart,
        string $periodEnd,
        ?string $reason = null,
    ): TransactionAnomalyResolution {
        $category = $space->categories()->where('id', $categoryId)->where('type', 'expense')->first();
        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'Kategori pengeluaran tidak ditemukan pada ruang aktif.',
            ]);
        }

        $cleanReason = $this->sanitizeReason($reason);

        $spikes = $this->detectCategorySpikes($space, $periodStart, $periodEnd, null, false);
        $matchingSpike = collect($spikes)->firstWhere('category_id', $categoryId);

        $resolution = DB::transaction(function () use ($space, $actor, $category, $periodStart, $periodEnd, $cleanReason, $matchingSpike): TransactionAnomalyResolution {
            return $this->upsertCategorySpikeResolution(
                $space,
                $actor,
                $category->id,
                $periodStart,
                $periodEnd,
                $cleanReason,
                [
                    'category_name' => $category->name,
                    'reason' => $matchingSpike['reason'] ?? null,
                ]
            );
        });

        $reasonSuffix = $cleanReason !== null ? " (Alasan: {$cleanReason})" : '';
        $this->activityLog->log(
            module: 'transaction',
            action: 'anomaly_resolved',
            description: "Menandai lonjakan kategori '{$category->name}' ({$periodStart} s/d {$periodEnd}) sebagai bukan anomali{$reasonSuffix}",
            space: $space,
            actor: $actor,
            subject: $category,
            subjectLabel: $category->name,
            properties: [
                'types' => [TransactionAnomalyResolution::TYPE_SPIKE],
                'scope' => TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'reason' => $cleanReason,
            ],
        );

        return $resolution;
    }

    /**
     * Tandai bukan anomali secara massal untuk sejumlah transaksi terpilih.
     *
     * @param  list<int>  $transactionIds
     * @param  list<string>  $types
     * @return array{resolved_transactions_count: int, resolutions_count: int}
     */
    public function bulkResolveAnomalies(
        Space $space,
        User $actor,
        array $transactionIds,
        array $types,
        string $spikeScope = TransactionAnomalyResolution::SCOPE_TRANSACTION,
        ?string $periodStart = null,
        ?string $periodEnd = null,
        ?string $reason = null,
    ): array {
        $uniqueIds = array_values(array_unique(array_map('intval', $transactionIds)));
        $requestedTypes = $this->normalizeRequestedTypes($types);
        $cleanReason = $this->sanitizeReason($reason);

        $transactions = FinancialTransaction::query()
            ->where('space_id', $space->id)
            ->whereIn('id', $uniqueIds)
            ->with(['category', 'entries.account'])
            ->get()
            ->keyBy('id');

        if ($transactions->count() !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'transaction_ids' => 'Sebagian transaksi tidak ditemukan atau bukan milik ruang aktif.',
            ]);
        }

        if ($transactions->contains(fn (FinancialTransaction $tx): bool => $tx->isVoid())) {
            throw ValidationException::withMessages([
                'transaction_ids' => 'Transaksi berstatus void tidak dapat diproses pada resolve anomali massal.',
            ]);
        }

        $orderedTransactions = collect($uniqueIds)->map(fn (int $id): FinancialTransaction => $transactions->get($id));
        $flagsByTxId = $this->detectForTransactions($space, $orderedTransactions, null, $periodStart, $periodEnd);

        $outcome = DB::transaction(function () use (
            $space,
            $actor,
            $orderedTransactions,
            $flagsByTxId,
            $requestedTypes,
            $spikeScope,
            $periodStart,
            $periodEnd,
            $cleanReason
        ): array {
            $resolvedTxCount = 0;
            $savedResolutions = collect();
            $clearedDuplicatePairs = [];
            $resolvedCategoryPeriodKeys = [];

            foreach ($orderedTransactions as $tx) {
                $flags = $flagsByTxId[$tx->id] ?? null;
                if (! $flags || empty($flags['has_anomaly'])) {
                    continue;
                }

                $applied = $this->applyResolutionsForSingleTransaction(
                    $space,
                    $tx,
                    $actor,
                    $flags,
                    $requestedTypes,
                    $spikeScope,
                    $periodStart,
                    $periodEnd,
                    $cleanReason,
                    null,
                    $clearedDuplicatePairs,
                    $resolvedCategoryPeriodKeys
                );

                foreach ($applied['saved'] as $res) {
                    $savedResolutions->push($res);
                }

                if ($applied['matched']) {
                    $resolvedTxCount++;
                }
            }

            return [
                'resolved_transactions_count' => $resolvedTxCount,
                'resolutions_count' => $savedResolutions->count(),
                'saved' => $savedResolutions,
            ];
        });

        if ($outcome['resolved_transactions_count'] === 0) {
            throw ValidationException::withMessages([
                'transaction_ids' => 'Tidak ada transaksi dengan anomali aktif yang cocok untuk diselesaikan.',
            ]);
        }

        $reasonSuffix = $cleanReason !== null ? " (Alasan: {$cleanReason})" : '';
        $this->activityLog->log(
            module: 'transaction',
            action: 'anomaly_resolved',
            description: "Menandai bukan anomali secara massal pada {$outcome['resolved_transactions_count']} transaksi{$reasonSuffix}",
            space: $space,
            actor: $actor,
            properties: [
                'transaction_ids' => $uniqueIds,
                'types' => $requestedTypes,
                'spike_scope' => $spikeScope,
                'resolved_transactions_count' => $outcome['resolved_transactions_count'],
                'reason' => $cleanReason,
            ],
        );

        return [
            'resolved_transactions_count' => $outcome['resolved_transactions_count'],
            'resolutions_count' => $outcome['resolutions_count'],
        ];
    }

    /**
     * Batalkan status resolve agar anomali dievaluasi ulang oleh sistem.
     */
    public function reopenResolution(TransactionAnomalyResolution $resolution, User $actor): TransactionAnomalyResolution
    {
        if (! $resolution->isActive()) {
            return $resolution;
        }

        $resolution->loadMissing(['space', 'transaction', 'category']);

        $resolution->forceFill([
            'reopened_by' => $actor->id,
            'reopened_at' => now(),
        ])->save();

        $subject = $resolution->transaction ?? $resolution->category;
        $subjectLabel = $resolution->transaction
            ? "#{$resolution->transaction->id} {$resolution->transaction->description}"
            : ($resolution->category?->name ?? 'Kategori');

        $this->activityLog->log(
            module: 'transaction',
            action: 'anomaly_reopened',
            description: "Membuka kembali status anomali [{$resolution->typeLabel()}] pada {$subjectLabel}",
            space: $resolution->space,
            actor: $actor,
            subject: $subject,
            subjectLabel: $subjectLabel,
            properties: [
                'resolution_id' => $resolution->id,
                'anomaly_type' => $resolution->anomaly_type,
                'scope' => $resolution->scope,
            ],
        );

        return $resolution;
    }

    /**
     * Ambil seluruh resolusi anomali aktif yang relevan dengan satu transaksi (untuk halaman detail).
     *
     * @return Collection<int, TransactionAnomalyResolution>
     */
    public function getResolutionsForTransaction(FinancialTransaction $transaction): Collection
    {
        $space = $transaction->space;
        if (! $space) {
            return collect();
        }

        $txDateStr = $transaction->transaction_date ? $transaction->transaction_date->toDateString() : null;

        return TransactionAnomalyResolution::query()
            ->where('space_id', $space->id)
            ->active()
            ->with(['resolver', 'category', 'transaction'])
            ->orderByDesc('resolved_at')
            ->get()
            ->filter(function (TransactionAnomalyResolution $res) use ($transaction, $txDateStr): bool {
                if ((int) $res->transaction_id === (int) $transaction->id) {
                    return true;
                }

                if ($res->anomaly_type === TransactionAnomalyResolution::TYPE_DUPLICATE && is_array($res->peer_transaction_ids)) {
                    return in_array((int) $transaction->id, array_map('intval', $res->peer_transaction_ids), true);
                }

                if (
                    $res->isCategoryPeriodScope()
                    && $transaction->isExpense()
                    && $transaction->category_id
                    && (int) $res->category_id === (int) $transaction->category_id
                    && $txDateStr !== null
                    && $res->period_start
                    && $res->period_end
                ) {
                    return $res->period_start->toDateString() <= $txDateStr
                        && $res->period_end->toDateString() >= $txDateStr;
                }

                return false;
            })
            ->values();
    }

    /**
     * Muat seluruh resolusi anomali aktif pada suatu ruang dalam satu kueri.
     *
     * @return array<string, mixed>
     */
    protected function loadActiveResolutions(Space $space): array
    {
        $active = TransactionAnomalyResolution::query()
            ->where('space_id', $space->id)
            ->active()
            ->with(['category', 'resolver'])
            ->orderByDesc('resolved_at')
            ->get();

        $dismissedDuplicatePairs = [];
        $dismissedAllDuplicateTxIds = [];
        $resolvedOutlierTxIds = [];
        $resolvedSpikeTxIds = [];
        $resolvedCategorySpikes = collect();

        foreach ($active as $resolution) {
            if ($resolution->anomaly_type === TransactionAnomalyResolution::TYPE_DUPLICATE) {
                $txId = (int) $resolution->transaction_id;
                $peers = $resolution->peer_transaction_ids;

                if (is_array($peers) && $peers !== []) {
                    foreach ($peers as $peerId) {
                        $pId = (int) $peerId;
                        if ($pId > 0 && $txId > 0) {
                            $pairKey = min($txId, $pId).'_'.max($txId, $pId);
                            $dismissedDuplicatePairs[$pairKey] = true;
                        }
                    }
                } elseif ($txId > 0) {
                    $dismissedAllDuplicateTxIds[$txId] = true;
                }
            } elseif ($resolution->anomaly_type === TransactionAnomalyResolution::TYPE_OUTLIER) {
                if ($resolution->transaction_id) {
                    $resolvedOutlierTxIds[(int) $resolution->transaction_id] = true;
                }
            } elseif ($resolution->anomaly_type === TransactionAnomalyResolution::TYPE_SPIKE) {
                if ($resolution->isCategoryPeriodScope()) {
                    $resolvedCategorySpikes->push($resolution);
                } elseif ($resolution->transaction_id) {
                    $resolvedSpikeTxIds[(int) $resolution->transaction_id] = true;
                }
            }
        }

        return [
            'all' => $active,
            'count' => $active->count(),
            'dismissed_duplicate_pairs' => $dismissedDuplicatePairs,
            'dismissed_all_duplicate_tx_ids' => $dismissedAllDuplicateTxIds,
            'resolved_outlier_tx_ids' => array_keys($resolvedOutlierTxIds),
            'resolved_spike_tx_ids' => array_keys($resolvedSpikeTxIds),
            'resolved_category_spikes' => $resolvedCategorySpikes,
        ];
    }

    /**
     * @param  array<string, mixed>  $resolutions
     */
    protected function isDuplicatePairDismissed(int $idA, int $idB, array $resolutions): bool
    {
        if (isset($resolutions['dismissed_all_duplicate_tx_ids'][$idA]) || isset($resolutions['dismissed_all_duplicate_tx_ids'][$idB])) {
            return true;
        }

        $pairKey = min($idA, $idB).'_'.max($idA, $idB);

        return isset($resolutions['dismissed_duplicate_pairs'][$pairKey]);
    }

    /**
     * @param  Collection<int, TransactionAnomalyResolution>  $resolvedCategorySpikes
     */
    protected function isCategorySpikeResolvedForPeriod(
        int $categoryId,
        string $startDate,
        string $endDate,
        Collection $resolvedCategorySpikes
    ): bool {
        return $resolvedCategorySpikes->contains(function (TransactionAnomalyResolution $res) use ($categoryId, $startDate, $endDate): bool {
            if ((int) $res->category_id !== $categoryId || ! $res->period_start || ! $res->period_end) {
                return false;
            }

            return $res->period_start->toDateString() <= $endDate
                && $res->period_end->toDateString() >= $startDate;
        });
    }

    /**
     * @param  Collection<int, TransactionAnomalyResolution>  $resolvedCategorySpikes
     */
    protected function isCategorySpikeResolvedForDate(
        int $categoryId,
        string $txDate,
        Collection $resolvedCategorySpikes
    ): bool {
        return $resolvedCategorySpikes->contains(function (TransactionAnomalyResolution $res) use ($categoryId, $txDate): bool {
            if ((int) $res->category_id !== $categoryId || ! $res->period_start || ! $res->period_end) {
                return false;
            }

            return $res->period_start->toDateString() <= $txDate
                && $res->period_end->toDateString() >= $txDate;
        });
    }

    /**
     * Kumpulkan ID seluruh transaksi yang terdampak resolusi aktif (untuk filter status resolved).
     *
     * @param  array<string, mixed>  $resolutions
     * @return list<int>
     */
    protected function collectResolvedTransactionIds(Space $space, array $resolutions): array
    {
        $ids = [];

        foreach ($resolutions['all'] as $resolution) {
            if ($resolution->transaction_id) {
                $ids[(int) $resolution->transaction_id] = true;
            }

            if ($resolution->anomaly_type === TransactionAnomalyResolution::TYPE_DUPLICATE && is_array($resolution->peer_transaction_ids)) {
                foreach ($resolution->peer_transaction_ids as $peerId) {
                    $pId = (int) $peerId;
                    if ($pId > 0) {
                        $ids[$pId] = true;
                    }
                }
            }
        }

        if ($resolutions['resolved_category_spikes']->isNotEmpty()) {
            $catSpikeIds = FinancialTransaction::query()
                ->where('space_id', $space->id)
                ->where('status', 'posted')
                ->where('type', 'expense')
                ->where(function (Builder $q) use ($resolutions): void {
                    foreach ($resolutions['resolved_category_spikes'] as $catRes) {
                        if ($catRes->category_id && $catRes->period_start && $catRes->period_end) {
                            $q->orWhere(function (Builder $sub) use ($catRes): void {
                                $sub->where('category_id', $catRes->category_id)
                                    ->whereBetween('transaction_date', [
                                        $catRes->period_start->toDateString(),
                                        $catRes->period_end->toDateString(),
                                    ]);
                            });
                        }
                    }
                })
                ->pluck('id');

            foreach ($catSpikeIds as $txId) {
                $ids[(int) $txId] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  list<string>  $types
     * @return list<string>
     */
    protected function normalizeRequestedTypes(array $types): array
    {
        $valid = [
            TransactionAnomalyResolution::TYPE_DUPLICATE,
            TransactionAnomalyResolution::TYPE_OUTLIER,
            TransactionAnomalyResolution::TYPE_SPIKE,
        ];

        if ($types === [] || in_array('all', $types, true)) {
            return $valid;
        }

        return array_values(array_intersect($valid, array_map('strval', $types)));
    }

    protected function sanitizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $trimmed = trim($reason);

        return $trimmed !== '' ? mb_substr($trimmed, 0, 255) : null;
    }

    /**
     * @param  list<int>  $peers
     * @param  array<string, mixed>  $snapshot
     */
    protected function upsertDuplicateResolution(
        Space $space,
        FinancialTransaction $transaction,
        User $actor,
        array $peers,
        ?string $reason,
        array $snapshot = []
    ): TransactionAnomalyResolution {
        $existing = TransactionAnomalyResolution::query()
            ->where('space_id', $space->id)
            ->where('transaction_id', $transaction->id)
            ->where('anomaly_type', TransactionAnomalyResolution::TYPE_DUPLICATE)
            ->active()
            ->first();

        if ($existing) {
            $mergedPeers = array_values(array_unique(array_merge(
                array_map('intval', $existing->peer_transaction_ids ?? []),
                $peers
            )));
            $existing->forceFill([
                'peer_transaction_ids' => $mergedPeers,
                'reason' => $reason ?? $existing->reason,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
            ])->save();

            return $existing;
        }

        return TransactionAnomalyResolution::create([
            'space_id' => $space->id,
            'anomaly_type' => TransactionAnomalyResolution::TYPE_DUPLICATE,
            'scope' => TransactionAnomalyResolution::SCOPE_TRANSACTION,
            'transaction_id' => $transaction->id,
            'peer_transaction_ids' => array_values(array_unique($peers)),
            'snapshot' => $snapshot,
            'reason' => $reason,
            'resolved_by' => $actor->id,
            'resolved_at' => now(),
        ]);
    }

    /**
     * Terapkan resolusi untuk anomali yang aktif pada satu transaksi sambil menghindari duplikasi pasangan/kategori dalam batch.
     *
     * @param  array<string, mixed>  $flags
     * @param  list<string>  $requestedTypes
     * @param  list<int>|null  $peerTransactionIds
     * @param  array<string, bool>  $clearedDuplicatePairs
     * @param  array<string, bool>  $resolvedCategoryPeriodKeys
     * @return array{matched: bool, saved: Collection<int, TransactionAnomalyResolution>}
     */
    protected function applyResolutionsForSingleTransaction(
        Space $space,
        FinancialTransaction $transaction,
        User $actor,
        array $flags,
        array $requestedTypes,
        string $spikeScope,
        ?string $periodStart,
        ?string $periodEnd,
        ?string $cleanReason,
        ?array $peerTransactionIds,
        array &$clearedDuplicatePairs,
        array &$resolvedCategoryPeriodKeys,
    ): array {
        $saved = collect();
        $matched = false;

        if (in_array(TransactionAnomalyResolution::TYPE_DUPLICATE, $requestedTypes, true) && ! empty($flags['is_duplicate'])) {
            $detectedPeers = array_map('intval', $flags['duplicate_with'] ?? []);
            $candidatePeers = $peerTransactionIds !== null && $peerTransactionIds !== []
                ? array_values(array_intersect($detectedPeers, array_map('intval', $peerTransactionIds)))
                : $detectedPeers;

            if ($candidatePeers === []) {
                $candidatePeers = $detectedPeers;
            }

            $remainingPeers = [];
            foreach ($candidatePeers as $peerId) {
                $pairKey = min($transaction->id, $peerId).'_'.max($transaction->id, $peerId);
                if (! isset($clearedDuplicatePairs[$pairKey])) {
                    $remainingPeers[] = $peerId;
                    $clearedDuplicatePairs[$pairKey] = true;
                }
            }

            if ($remainingPeers !== []) {
                $saved->push($this->upsertDuplicateResolution(
                    $space,
                    $transaction,
                    $actor,
                    $remainingPeers,
                    $cleanReason,
                    [
                        'reason' => $flags['duplicate_reason'] ?? null,
                        'amount' => $transaction->totalAmount(),
                    ]
                ));
            }

            if ($candidatePeers !== []) {
                $matched = true;
            }
        }

        if (in_array(TransactionAnomalyResolution::TYPE_OUTLIER, $requestedTypes, true) && ! empty($flags['is_outlier'])) {
            $saved->push($this->upsertSingleTransactionResolution(
                $space,
                $transaction,
                $actor,
                TransactionAnomalyResolution::TYPE_OUTLIER,
                $cleanReason,
                [
                    'reason' => $flags['outlier_data']['reason'] ?? null,
                    'amount' => $transaction->totalAmount(),
                    'multiplier' => $flags['outlier_data']['multiplier'] ?? null,
                ]
            ));
            $matched = true;
        }

        if (in_array(TransactionAnomalyResolution::TYPE_SPIKE, $requestedTypes, true) && ! empty($flags['is_category_spike']) && $transaction->category_id) {
            if ($spikeScope === TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD) {
                $txDate = $transaction->transaction_date ? Carbon::parse($transaction->transaction_date) : $space->now();
                $pStart = $periodStart ?: $txDate->copy()->startOfMonth()->toDateString();
                $pEnd = $periodEnd ?: $txDate->copy()->endOfMonth()->toDateString();
                $catPeriodKey = $transaction->category_id.'_'.$pStart.'_'.$pEnd;

                if (! isset($resolvedCategoryPeriodKeys[$catPeriodKey])) {
                    $resolvedCategoryPeriodKeys[$catPeriodKey] = true;
                    $saved->push($this->upsertCategorySpikeResolution(
                        $space,
                        $actor,
                        (int) $transaction->category_id,
                        $pStart,
                        $pEnd,
                        $cleanReason,
                        [
                            'category_name' => $transaction->category?->name,
                            'reason' => $flags['spike_data']['reason'] ?? null,
                        ]
                    ));
                }
            } else {
                $saved->push($this->upsertSingleTransactionResolution(
                    $space,
                    $transaction,
                    $actor,
                    TransactionAnomalyResolution::TYPE_SPIKE,
                    $cleanReason,
                    [
                        'category_name' => $transaction->category?->name,
                        'reason' => $flags['spike_data']['reason'] ?? null,
                    ],
                    (int) $transaction->category_id
                ));
            }

            $matched = true;
        }

        return [
            'matched' => $matched,
            'saved' => $saved,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function upsertSingleTransactionResolution(
        Space $space,
        FinancialTransaction $transaction,
        User $actor,
        string $anomalyType,
        ?string $reason,
        array $snapshot = [],
        ?int $categoryId = null
    ): TransactionAnomalyResolution {
        $existing = TransactionAnomalyResolution::query()
            ->where('space_id', $space->id)
            ->where('transaction_id', $transaction->id)
            ->where('anomaly_type', $anomalyType)
            ->where('scope', TransactionAnomalyResolution::SCOPE_TRANSACTION)
            ->active()
            ->first();

        if ($existing) {
            $existing->forceFill([
                'reason' => $reason ?? $existing->reason,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
            ])->save();

            return $existing;
        }

        return TransactionAnomalyResolution::create([
            'space_id' => $space->id,
            'anomaly_type' => $anomalyType,
            'scope' => TransactionAnomalyResolution::SCOPE_TRANSACTION,
            'transaction_id' => $transaction->id,
            'category_id' => $categoryId,
            'snapshot' => $snapshot,
            'reason' => $reason,
            'resolved_by' => $actor->id,
            'resolved_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function upsertCategorySpikeResolution(
        Space $space,
        User $actor,
        int $categoryId,
        string $periodStart,
        string $periodEnd,
        ?string $reason,
        array $snapshot = []
    ): TransactionAnomalyResolution {
        $existing = TransactionAnomalyResolution::query()
            ->where('space_id', $space->id)
            ->where('anomaly_type', TransactionAnomalyResolution::TYPE_SPIKE)
            ->where('scope', TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD)
            ->where('category_id', $categoryId)
            ->whereDate('period_start', $periodStart)
            ->whereDate('period_end', $periodEnd)
            ->active()
            ->first();

        if ($existing) {
            $existing->forceFill([
                'reason' => $reason ?? $existing->reason,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
            ])->save();

            return $existing;
        }

        return TransactionAnomalyResolution::create([
            'space_id' => $space->id,
            'anomaly_type' => TransactionAnomalyResolution::TYPE_SPIKE,
            'scope' => TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD,
            'category_id' => $categoryId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'snapshot' => $snapshot,
            'reason' => $reason,
            'resolved_by' => $actor->id,
            'resolved_at' => now(),
        ]);
    }
}
