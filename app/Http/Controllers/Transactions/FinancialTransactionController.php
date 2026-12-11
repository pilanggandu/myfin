<?php

namespace App\Http\Controllers\Transactions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\BulkCorrectTransactionsRequest;
use App\Http\Requests\Transaction\BulkResolveTransactionAnomaliesRequest;
use App\Http\Requests\Transaction\RefundTransactionRequest;
use App\Http\Requests\Transaction\ResolveCategorySpikeRequest;
use App\Http\Requests\Transaction\ResolveTransactionAnomalyRequest;
use App\Http\Requests\Transaction\SplitPaymentRequest;
use App\Http\Requests\Transaction\SplitTransactionRequest;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\TransactionAnomalyResolution;
use App\Services\TransactionAnomalyService;
use App\Services\TransactionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FinancialTransactionController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService,
        protected TransactionAnomalyService $anomalyService
    ) {}

    public function index(Request $request): View
    {
        $space = app('currentSpace');

        $query = $space->financialTransactions()
            ->with(['category', 'feeCategory', 'entries.account', 'creator', 'member', 'installmentPlan', 'splits.category', 'splits.member', 'refundedTransaction', 'refunds.entries', 'receivableDisbursement', 'receivablePayment.receivable']);

        $sort = $request->input('sort', 'date_desc');
        if ($sort === 'date_asc' || $request->input('direction') === 'asc') {
            $query->oldestFirst();
        } elseif ($sort === 'amount_desc') {
            $query->orderByRaw(
                '(SELECT COALESCE(MAX(ABS(amount_signed)), 0) FROM transaction_entries WHERE transaction_entries.transaction_id = financial_transactions.id) DESC'
            )->latestFirst();
        } elseif ($sort === 'amount_asc') {
            $query->orderByRaw(
                '(SELECT COALESCE(MAX(ABS(amount_signed)), 0) FROM transaction_entries WHERE transaction_entries.transaction_id = financial_transactions.id) ASC'
            )->latestFirst();
        } else {
            $query->latestFirst();
        }

        $this->applyIndexFilters($query, $request);

        $today = $space ? $space->now()->toDateString() : now()->toDateString();
        $showUpcoming = $request->boolean('include_future', false);

        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->end_date);
        } elseif (! $showUpcoming && (! $request->filled('start_date') || $request->start_date <= $today)) {
            $query->whereDate('transaction_date', '<=', $today);
        }

        $anomalyData = $space ? $this->anomalyService->detectAnomaliesForSpace(
            $space,
            $request->input('start_date'),
            $request->input('end_date'),
            $request->filled('account_id') ? (int) $request->account_id : null
        ) : [
            'period_start' => $today,
            'period_end' => $today,
            'summary' => ['total_anomalies' => 0, 'duplicate_count' => 0, 'outlier_count' => 0, 'spike_count' => 0, 'resolved_count' => 0],
            'duplicates' => [],
            'outliers' => [],
            'spikes' => [],
            'all_flagged_ids' => [],
            'duplicate_ids' => [],
            'outlier_ids' => [],
            'spike_ids' => [],
            'spiked_category_ids' => [],
            'resolved_spike_tx_ids' => [],
            'resolved_transaction_ids' => [],
            'active_category_spike_resolutions' => collect(),
        ];

        $unusual = $request->input('unusual');
        if ($space && $request->filled('unusual')) {
            if ($unusual === 'duplicate') {
                $query->whereIn('financial_transactions.id', $anomalyData['duplicate_ids']);
            } elseif ($unusual === 'outlier') {
                $query->whereIn('financial_transactions.id', $anomalyData['outlier_ids']);
            } elseif ($unusual === 'spike') {
                $query->whereIn('financial_transactions.id', $anomalyData['spike_ids']);
            } elseif ($unusual === 'resolved') {
                $query->whereIn('financial_transactions.id', $anomalyData['resolved_transaction_ids']);
            } elseif (in_array($unusual, ['all', '1', 'true'], true)) {
                $query->whereIn('financial_transactions.id', $anomalyData['all_flagged_ids']);
            }
        }

        $upcomingQuery = $space->financialTransactions()
            ->whereDate('transaction_date', '>', $today);

        $this->applyIndexFilters($upcomingQuery, $request, forUpcomingCount: true);

        $upcomingCount = $upcomingQuery->count();

        $transactions = $query->paginate(15)->withQueryString();
        $flaggedPeriodStart = $request->filled('start_date') && $request->filled('end_date') ? $request->input('start_date') : null;
        $flaggedPeriodEnd = $request->filled('start_date') && $request->filled('end_date') ? $request->input('end_date') : null;
        $flaggedTransactionIds = $space
            ? $this->anomalyService->detectForTransactions($space, $transactions, null, $flaggedPeriodStart, $flaggedPeriodEnd)
            : [];
        $anomalySummary = $anomalyData['summary'];
        $anomalySpikes = $anomalyData['spikes'];
        $anomalyPeriodStart = $anomalyData['period_start'];
        $anomalyPeriodEnd = $anomalyData['period_end'];
        $activeCategorySpikeResolutions = $anomalyData['active_category_spike_resolutions'];
        $resolvedAnomalyCount = $anomalyData['summary']['resolved_count'] ?? 0;

        $accounts = $space->activeAccounts()->orderBy('name')->get();
        $recentAccountIds = $space->recentAccountIds(limit: 5);
        $incomeCategories = $space->categories()->income()->orderBy('name')->get();
        $expenseCategories = $space->categories()->expense()->orderBy('name')->get();
        $members = $space->customMembers()->active()->orderBy('name')->get();
        $recentCategoryIds = $space->recentCategoryIds(null, 6, activeOnly: false);
        $recentFilterCategories = $this->orderCategoriesByIds(
            $expenseCategories->concat($incomeCategories),
            $recentCategoryIds
        );
        $activeIncomeCategories = $incomeCategories
            ->filter(fn (Category $category): bool => ! $category->isArchived())
            ->values();
        $activeExpenseCategories = $expenseCategories
            ->filter(fn (Category $category): bool => ! $category->isArchived())
            ->values();
        $recentIncomeCategoryIds = $space->recentCategoryIds('income', 6);
        $recentExpenseCategoryIds = $space->recentCategoryIds('expense', 6);

        return view('transactions.index', compact(
            'transactions',
            'accounts',
            'recentAccountIds',
            'incomeCategories',
            'expenseCategories',
            'activeIncomeCategories',
            'activeExpenseCategories',
            'recentIncomeCategoryIds',
            'recentExpenseCategoryIds',
            'members',
            'recentCategoryIds',
            'recentFilterCategories',
            'upcomingCount',
            'showUpcoming',
            'today',
            'anomalySummary',
            'anomalySpikes',
            'anomalyPeriodStart',
            'anomalyPeriodEnd',
            'activeCategorySpikeResolutions',
            'resolvedAnomalyCount',
            'flaggedTransactionIds',
            'unusual'
        ));
    }

    protected function applyIndexFilters(Builder|HasMany $query, Request $request, bool $forUpcomingCount = false): void
    {
        if ($request->filled('type') && in_array($request->type, ['income', 'expense', 'transfer', 'credit_payment', 'refund', 'receivable_disbursement', 'receivable_repayment'])) {
            $query->where('type', $request->type);
        }

        $status = $request->input('status', 'posted');
        if ($status !== 'all') {
            if (! $forUpcomingCount && in_array($status, ['posted', 'void'])) {
                $query->where('status', $status);
            } else {
                $query->where('status', 'posted');
            }
        }

        if ($request->filled('category_id')) {
            $categoryId = (int) $request->category_id;
            $query->where(function (Builder $q) use ($categoryId): void {
                $q->where('financial_transactions.category_id', $categoryId)
                    ->orWhere('financial_transactions.fee_category_id', $categoryId)
                    ->orWhereHas('splits', fn (Builder $sq) => $sq->where('category_id', $categoryId));
            });
        }

        if ($request->filled('member_id')) {
            $memberId = (int) $request->member_id;
            $query->where(function (Builder $q) use ($memberId): void {
                $q->where('financial_transactions.member_id', $memberId)
                    ->orWhereHas('splits', fn (Builder $sq) => $sq->where('member_id', $memberId));
            });
        }

        if ($request->filled('account_id')) {
            $query->whereHas('entries', function ($q) use ($request) {
                $q->where('account_id', $request->account_id);
            });
        }

        if ($request->filled('min_amount')) {
            $minAmount = FinancialTransaction::parseSearchableAmount((string) $request->input('min_amount'));
            if ($minAmount !== null) {
                $query->whereHas('entries', function (Builder $q) use ($minAmount): void {
                    $q->where('amount_signed', '>=', $minAmount)
                        ->orWhere('amount_signed', '<=', -$minAmount);
                });
            }
        }

        if ($request->filled('max_amount')) {
            $maxAmount = FinancialTransaction::parseSearchableAmount((string) $request->input('max_amount'));
            if ($maxAmount !== null) {
                $query->whereHas('entries', function (Builder $q) use ($maxAmount): void {
                    $q->whereBetween('amount_signed', [-$maxAmount, $maxAmount]);
                });
            }
        }

        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }
    }

    /**
     * Order a category collection by an explicit list of recent category IDs.
     *
     * @param  Collection<int, Category>  $categories
     * @param  list<int>  $orderedIds
     * @return Collection<int, Category>
     */
    protected function orderCategoriesByIds($categories, array $orderedIds)
    {
        $byId = $categories->keyBy('id');

        return collect($orderedIds)
            ->map(fn (int $id) => $byId->get($id))
            ->filter()
            ->values();
    }

    public function create(Request $request): View
    {
        $space = app('currentSpace');
        $accounts = $space->activeAccounts()->orderByDesc('is_default')->orderBy('name')->get();
        $defaultAccount = $space->defaultAccount();
        $recentAccountIds = $space->recentAccountIds(limit: 5);
        $incomeCategories = $space->activeCategories()->income()->orderBy('name')->get();
        $expenseCategories = $space->activeCategories()->expense()->orderBy('name')->get();
        $recentIncomeCategoryIds = $space->recentCategoryIds('income', 5);
        $recentExpenseCategoryIds = $space->recentCategoryIds('expense', 5);
        $members = $space->customMembers()->active()->orderBy('name')->get();
        $requestKey = (string) Str::uuid();

        $defaultType = $request->get('type', 'expense');
        if (! in_array($defaultType, ['expense', 'income', 'transfer'], true)) {
            $defaultType = 'expense';
        }

        return view('transactions.create', compact(
            'accounts',
            'defaultAccount',
            'recentAccountIds',
            'incomeCategories',
            'expenseCategories',
            'recentIncomeCategoryIds',
            'recentExpenseCategoryIds',
            'members',
            'requestKey',
            'defaultType'
        ));
    }

    public function store(StoreTransactionRequest $request): RedirectResponse|JsonResponse
    {
        $space = app('currentSpace');
        $user = $request->user();
        $validated = $request->validated();

        $transaction = match ($validated['type']) {
            'income' => $this->transactionService->recordIncome($space, $user, $validated),
            'expense' => $this->transactionService->recordExpense($space, $user, $validated),
            'transfer' => $this->transactionService->recordTransfer($space, $user, $validated),
        };

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Transaksi berhasil dicatat.',
                'transaction' => [
                    'id' => $transaction->id,
                    'description' => $transaction->description,
                    'type' => $transaction->type,
                    'category_id' => $transaction->category_id,
                    'amount' => $transaction->totalAmount(),
                ],
                'recent_category_ids' => [
                    'income' => $space->recentCategoryIds('income', 5),
                    'expense' => $space->recentCategoryIds('expense', 5),
                ],
                'recent_account_ids' => $space->recentAccountIds(limit: 5),
            ]);
        }

        if ($request->input('action') === 'save_and_again' || $request->boolean('save_and_again')) {
            $redirectParams = [
                'type' => $validated['type'],
                'date' => $validated['transaction_date'],
            ];

            if (! empty($validated['transaction_time'])) {
                $redirectParams['time'] = $validated['transaction_time'];
            }

            if (! empty($validated['account_id'])) {
                $redirectParams['account_id'] = $validated['account_id'];
            } elseif (! empty($validated['source_account_id'])) {
                $redirectParams['source_account_id'] = $validated['source_account_id'];
            }

            if ($request->filled('return_to')) {
                $redirectParams['return_to'] = $request->input('return_to');
            }

            return redirect()->route('transactions.create', $redirectParams)
                ->with('success', 'Transaksi berhasil dicatat. Silakan input transaksi berikutnya.');
        }

        $returnTo = $request->input('return_to');
        if (! empty($returnTo) && is_string($returnTo)) {
            if ((str_starts_with($returnTo, '/') && ! str_starts_with($returnTo, '//')) || str_starts_with($returnTo, url('/'))) {
                return redirect()->to($returnTo)
                    ->with('success', 'Transaksi berhasil dicatat.');
            }
        }

        return redirect()->route('transactions.index')
            ->with('success', 'Transaksi berhasil dicatat.');
    }

    public function show(FinancialTransaction $transaction): View
    {
        Gate::authorize('view', $transaction);

        $transaction->load([
            'entries.account',
            'category',
            'feeCategory',
            'creator',
            'updater',
            'revisions.actor',
            'member',
            'splits.category',
            'splits.member',
            'installmentPlan',
            'refundedTransaction.entries.account',
            'refunds.entries.account',
            'receivableDisbursement',
            'receivablePersonalExpense',
            'receivablePayment.receivable',
            'receivableInterestPayment.receivable',
        ]);

        $anomalyData = $this->anomalyService->detectAnomaliesForSingleTransaction($transaction);
        $resolvedAnomalies = $this->anomalyService->getResolutionsForTransaction($transaction);

        $space = $transaction->space;
        $accounts = $space->activeAccounts()->orderBy('name')->get();
        $categories = $space->activeCategories()
            ->where('type', $transaction->type === 'income' ? 'income' : 'expense')
            ->orderBy('name')
            ->get();
        $members = $space->customMembers()->active()->orderBy('name')->get();

        return view('transactions.show', compact('transaction', 'anomalyData', 'resolvedAnomalies', 'categories', 'members', 'accounts'));
    }

    public function edit(FinancialTransaction $transaction): View|RedirectResponse
    {
        Gate::authorize('update', $transaction);

        if ($transaction->isVoid()) {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi yang telah dibatalkan tidak dapat diubah.');
        }

        if ($transaction->isRefund()) {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi refund tidak dapat dikoreksi secara langsung. Batalkan (void) transaksi refund ini lalu catat ulang refund pada transaksi asal.');
        }

        if ($transaction->isReceivableFlow()) {
            return redirect()->route('transactions.show', $transaction)
                ->with('error', 'Transaksi piutang dikelola melalui modul Piutang & Talangan. Batalkan (void) transaksi ini jika ingin membatalkan mutasi terkait.');
        }

        $space = $transaction->space;
        $accounts = $space->activeAccounts()->orderBy('name')->get();
        $recentAccountIds = $space->recentAccountIds(limit: 5);
        $incomeCategories = $space->activeCategories()->income()->orderBy('name')->get();
        $expenseCategories = $space->activeCategories()->expense()->orderBy('name')->get();
        $recentIncomeCategoryIds = $space->recentCategoryIds('income', 5);
        $recentExpenseCategoryIds = $space->recentCategoryIds('expense', 5);
        $members = $space->customMembers()->active()->orderBy('name')->get();

        $transaction->load(['entries.account', 'category', 'feeCategory', 'member', 'splits.category', 'splits.member']);

        return view('transactions.edit', compact(
            'transaction',
            'accounts',
            'recentAccountIds',
            'incomeCategories',
            'expenseCategories',
            'recentIncomeCategoryIds',
            'recentExpenseCategoryIds',
            'members'
        ));
    }

    public function update(UpdateTransactionRequest $request, FinancialTransaction $transaction): RedirectResponse
    {
        Gate::authorize('update', $transaction);

        $validated = $request->validated();
        $reason = $validated['reason'] ?? null;

        $this->transactionService->correctTransaction($transaction, $request->user(), $validated, $reason);

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaksi berhasil dikoreksi.');
    }

    public function void(Request $request, FinancialTransaction $transaction): RedirectResponse
    {
        Gate::authorize('void', $transaction);

        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->transactionService->voidTransaction($transaction, $request->user(), $request->reason);

        return redirect()->route('transactions.index')
            ->with('success', 'Transaksi berhasil dibatalkan (void).');
    }

    public function refund(RefundTransactionRequest $request, FinancialTransaction $transaction): RedirectResponse
    {
        Gate::authorize('refund', $transaction);

        $refundTransaction = $this->transactionService->refundTransaction(
            $transaction,
            $request->user(),
            $request->validated()
        );

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Refund sebesar Rp '.number_format($refundTransaction->totalAmount(), 0, ',', '.').' berhasil dicatat (#'.$refundTransaction->id.').');
    }

    public function destroy(Request $request, FinancialTransaction $transaction): RedirectResponse
    {
        Gate::authorize('delete', $transaction);

        $this->transactionService->deleteVoidTransaction($transaction, $request->user());

        $previousUrl = url()->previous();
        $indexPath = route('transactions.index', [], false);
        if (parse_url($previousUrl, PHP_URL_PATH) === $indexPath) {
            return redirect()->to($previousUrl)
                ->with('success', 'Transaksi void berhasil dihapus permanen.');
        }

        return redirect()->route('transactions.index')
            ->with('success', 'Transaksi void berhasil dihapus permanen.');
    }

    /**
     * Terapkan koreksi atau pembatalan (void) seragam secara massal pada transaksi terpilih.
     */
    public function bulkCorrect(BulkCorrectTransactionsRequest $request): RedirectResponse|JsonResponse
    {
        $space = app('currentSpace');
        $validated = $request->validated();

        $updated = $this->transactionService->bulkCorrectTransactions($space, $request->user(), $validated);
        $count = $updated->count();
        $action = $validated['action'];

        $message = $action === 'void'
            ? "{$count} transaksi berhasil dibatalkan (void)."
            : "{$count} transaksi berhasil dikoreksi.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'updated_count' => $count,
                'action' => $action,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Pisahkan transaksi menjadi beberapa kategori atau member.
     */
    public function split(SplitTransactionRequest $request, FinancialTransaction $transaction): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $transaction);

        $validated = $request->validated();

        $updated = $this->transactionService->splitTransaction($transaction, $request->user(), $validated['splits']);

        $message = 'Transaksi berhasil dipisahkan ke '.$updated->splits->count().' alokasi kategori/member.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'transaction' => $updated,
            ]);
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', $message);
    }

    /**
     * Batalkan pemisahan transaksi (unsplit), kembalikan ke kategori tunggal.
     */
    public function unsplit(Request $request, FinancialTransaction $transaction): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $transaction);

        $fallbackCategoryId = $request->filled('fallback_category_id') ? (int) $request->input('fallback_category_id') : null;

        $updated = $this->transactionService->unsplitTransaction($transaction, $request->user(), $fallbackCategoryId);

        $message = 'Pemisahan transaksi berhasil dibatalkan.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'transaction' => $updated,
            ]);
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', $message);
    }

    /**
     * Pisahkan sumber rekening pembayaran (Split Payment).
     */
    public function splitPayment(SplitPaymentRequest $request, FinancialTransaction $transaction): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $transaction);

        $validated = $request->validated();

        $updated = $this->transactionService->splitPayment($transaction, $request->user(), $validated['payments']);

        $message = 'Sumber rekening pembayaran transaksi berhasil dibagi ke '.$updated->sourceEntries()->count().' rekening.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'transaction' => $updated,
            ]);
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', $message);
    }

    /**
     * Batalkan split payment, kembalikan ke satu rekening pembayaran tunggal.
     */
    public function unsplitPayment(Request $request, FinancialTransaction $transaction): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $transaction);

        $request->validate([
            'target_account_id' => ['required', 'integer'],
        ]);

        $updated = $this->transactionService->unsplitPayment(
            $transaction,
            $request->user(),
            (int) $request->input('target_account_id')
        );

        $message = 'Split payment berhasil dibatalkan dan dialihkan ke satu rekening.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'transaction' => $updated,
            ]);
        }

        return redirect()->route('transactions.show', $transaction)
            ->with('success', $message);
    }

    /**
     * Tandai anomali pada satu transaksi sebagai bukan anomali (resolved).
     */
    public function resolveAnomaly(ResolveTransactionAnomalyRequest $request, FinancialTransaction $transaction): RedirectResponse|JsonResponse
    {
        $currentSpace = app()->bound('currentSpace') ? app('currentSpace') : null;
        abort_if($currentSpace && (int) $transaction->space_id !== (int) $currentSpace->id, 404);

        Gate::authorize('update', $transaction);

        $validated = $request->validated();
        $saved = $this->anomalyService->resolveTransactionAnomaly(
            $transaction,
            $request->user(),
            $validated['anomaly_types'],
            $validated['spike_scope'] ?? TransactionAnomalyResolution::SCOPE_TRANSACTION,
            $validated['period_start'] ?? null,
            $validated['period_end'] ?? null,
            $validated['reason'] ?? null,
            $validated['peer_transaction_ids'] ?? null,
        );

        $message = ($validated['spike_scope'] ?? null) === TransactionAnomalyResolution::SCOPE_CATEGORY_PERIOD
            && $saved->contains(fn (TransactionAnomalyResolution $res): bool => $res->isCategoryPeriodScope())
            ? 'Lonjakan kategori pada periode ini berhasil ditandai bukan anomali.'
            : "Anomali pada transaksi #{$transaction->id} berhasil ditandai bukan anomali.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'resolutions_count' => $saved->count(),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Tandai lonjakan kategori pada periode tertentu sebagai bukan anomali.
     */
    public function resolveCategorySpike(ResolveCategorySpikeRequest $request): RedirectResponse|JsonResponse
    {
        $space = app('currentSpace');
        $validated = $request->validated();

        $resolution = $this->anomalyService->resolveCategorySpike(
            $space,
            $request->user(),
            (int) $validated['category_id'],
            $validated['period_start'],
            $validated['period_end'],
            $validated['reason'] ?? null,
        );

        $categoryName = $resolution->category?->name ?? 'Kategori';
        $message = "Lonjakan kategori {$categoryName} berhasil ditandai bukan anomali.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'resolution_id' => $resolution->id,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Tandai bukan anomali secara massal pada transaksi terpilih.
     */
    public function bulkResolveAnomalies(BulkResolveTransactionAnomaliesRequest $request): RedirectResponse|JsonResponse
    {
        $space = app('currentSpace');
        $validated = $request->validated();

        $result = $this->anomalyService->bulkResolveAnomalies(
            $space,
            $request->user(),
            $validated['transaction_ids'],
            $validated['anomaly_types'],
            $validated['spike_scope'] ?? TransactionAnomalyResolution::SCOPE_TRANSACTION,
            $validated['period_start'] ?? null,
            $validated['period_end'] ?? null,
            $validated['reason'] ?? null,
        );

        $count = $result['resolved_transactions_count'];
        $message = "{$count} transaksi berhasil ditandai bukan anomali.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'resolved_transactions_count' => $count,
                'resolutions_count' => $result['resolutions_count'],
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Batalkan status resolve agar anomali dievaluasi kembali oleh sistem.
     */
    public function reopenAnomalyResolution(Request $request, TransactionAnomalyResolution $resolution): RedirectResponse|JsonResponse
    {
        $currentSpace = app()->bound('currentSpace') ? app('currentSpace') : null;
        abort_if($currentSpace && (int) $resolution->space_id !== (int) $currentSpace->id, 404);

        $resolution->loadMissing('space');
        abort_unless($resolution->space && $resolution->space->hasMember($request->user()), 403);

        $this->anomalyService->reopenResolution($resolution, $request->user());

        $message = 'Status bukan anomali berhasil dibatalkan. Sistem akan memeriksa transaksi ini kembali.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }
}
