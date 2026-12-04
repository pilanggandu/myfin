<?php

namespace App\Http\Controllers\Receivables;

use App\Http\Controllers\Controller;
use App\Http\Requests\Receivable\RepayReceivableRequest;
use App\Http\Requests\Receivable\StoreReceivableRequest;
use App\Http\Requests\Receivable\UpdateReceivableRequest;
use App\Http\Requests\Receivable\WriteOffReceivableRequest;
use App\Models\Account;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Services\ReceivableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ReceivableController extends Controller
{
    public function __construct(
        protected ReceivableService $receivableService
    ) {}

    public function index(Request $request): View
    {
        $space = app('currentSpace');
        $now = $space ? $space->now() : Carbon::now('Asia/Jakarta');

        $tab = (string) $request->query('tab', 'active');
        if (! in_array($tab, ['active', 'settled', 'cancelled', 'all'], true)) {
            $tab = 'active';
        }

        $search = trim((string) $request->query('search', ''));
        $borrowerFilter = trim((string) $request->query('borrower', ''));

        $baseQuery = $space->receivables()
            ->with(['sourceAccount', 'member', 'payments.destinationAccount']);

        $allReceivables = (clone $baseQuery)->get();

        $activeReceivablesAll = $allReceivables->filter(fn (Receivable $r): bool => $r->isActive());
        $settledReceivablesAll = $allReceivables->filter(fn (Receivable $r): bool => $r->isPaid() || $r->isWrittenOff());
        $cancelledReceivablesAll = $allReceivables->filter(fn (Receivable $r): bool => $r->isCancelled());

        $activeTotalRemaining = round((float) $activeReceivablesAll->sum(fn (Receivable $r): float => $r->remainingAmount()), 2);
        $activeCount = $activeReceivablesAll->count();
        $totalRecoveredPrincipal = round((float) $allReceivables->where('status', '!=', 'cancelled')->sum('paid_amount'), 2);
        $settledCount = $settledReceivablesAll->count();
        $cancelledCount = $cancelledReceivablesAll->count();

        $overdueReceivables = $activeReceivablesAll->filter(fn (Receivable $r): bool => $r->isOverdue($now))->values();
        $overdueTotal = round((float) $overdueReceivables->sum(fn (Receivable $r): float => $r->remainingAmount()), 2);
        $dueSoonReceivables = $activeReceivablesAll->filter(function (Receivable $r) use ($now): bool {
            $days = $r->daysUntilDue($now);

            return $days !== null && $days >= 0 && $days <= 3;
        })->values();

        // Ringkasan saldo piutang aktif per peminjam untuk pemantauan cepat
        $borrowerSummaries = $activeReceivablesAll
            ->groupBy(fn (Receivable $r): string => mb_strtolower(trim($r->borrower_name)))
            ->map(function ($items): object {
                $first = $items->first();

                return (object) [
                    'borrower_name' => $first->borrower_name,
                    'count' => $items->count(),
                    'remaining' => round((float) $items->sum(fn (Receivable $r): float => $r->remainingAmount()), 2),
                    'principal' => round((float) $items->sum('principal_amount'), 2),
                    'has_overdue' => $items->contains(fn (Receivable $r): bool => $r->isOverdue()),
                ];
            })
            ->sortByDesc('remaining')
            ->values();

        $query = clone $baseQuery;

        if ($tab === 'active') {
            $query->active();
        } elseif ($tab === 'settled') {
            $query->settled();
        } elseif ($tab === 'cancelled') {
            $query->cancelled();
        }

        if ($borrowerFilter !== '') {
            $query->where('borrower_name', $borrowerFilter);
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $query->where(function ($q) use ($like): void {
                $q->where('borrower_name', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('notes', 'like', $like);
            });
        }

        $receivables = $query
            ->orderByRaw("CASE WHEN status IN ('unpaid', 'partial') THEN 0 WHEN status IN ('paid', 'written_off') THEN 1 ELSE 2 END")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC, due_date ASC')
            ->orderByDesc('lent_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $liquidAccounts = $space->activeAccounts()
            ->liquidAssets()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $incomeCategories = $space->activeCategories()->income()->orderBy('name')->get();
        $recentAccountIds = $space->recentAccountIds(limit: 5);

        return view('receivables.index', compact(
            'space',
            'now',
            'tab',
            'search',
            'borrowerFilter',
            'receivables',
            'allReceivables',
            'activeTotalRemaining',
            'activeCount',
            'totalRecoveredPrincipal',
            'settledCount',
            'cancelledCount',
            'overdueReceivables',
            'overdueTotal',
            'dueSoonReceivables',
            'borrowerSummaries',
            'liquidAccounts',
            'incomeCategories',
            'recentAccountIds'
        ));
    }

    public function create(Request $request): View
    {
        $space = app('currentSpace');
        $now = $space ? $space->now() : Carbon::now('Asia/Jakarta');

        $sourceAccounts = $space->activeAccounts()
            ->expenseSources()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $defaultAccount = $space->defaultAccount();
        $recentAccountIds = $space->recentAccountIds(limit: 5);
        $expenseCategories = $space->activeCategories()->expense()->orderBy('name')->get();
        $recentExpenseCategoryIds = $space->recentCategoryIds('expense', 5);
        $members = $space->customMembers()->active()->orderBy('name')->get();
        $requestKey = (string) Str::uuid();

        return view('receivables.create', compact(
            'space',
            'now',
            'sourceAccounts',
            'defaultAccount',
            'recentAccountIds',
            'expenseCategories',
            'recentExpenseCategoryIds',
            'members',
            'requestKey'
        ));
    }

    public function store(StoreReceivableRequest $request): RedirectResponse
    {
        $space = app('currentSpace');
        $validated = $request->validated();
        $validated['deduct_from_account'] = $request->boolean('deduct_from_account', true);

        $receivable = $this->receivableService->createReceivable($space, $request->user(), $validated);

        return redirect()->route('receivables.show', $receivable)
            ->with('success', "Piutang '{$receivable->title}' kepada {$receivable->borrower_name} berhasil dicatat.");
    }

    public function show(Receivable $receivable): View
    {
        Gate::authorize('view', $receivable);

        $space = $receivable->space;
        $now = $space->now();

        $receivable->load([
            'member',
            'sourceAccount',
            'disbursementTransaction.entries.account',
            'personalExpenseTransaction.category',
            'payments.destinationAccount',
            'payments.transaction.entries.account',
            'payments.interestTransaction.category',
            'payments.creator',
            'creator',
            'updater',
        ]);

        $liquidAccounts = $space->activeAccounts()
            ->liquidAssets()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $defaultRepayAccountId = ($receivable->sourceAccount && in_array($receivable->sourceAccount->type, ['bank', 'e-wallet', 'cash', 'investment'], true) && ! $receivable->sourceAccount->isArchived())
            ? $receivable->sourceAccount->id
            : ($space->defaultAccount()?->id ?? $liquidAccounts->first()?->id);

        $incomeCategories = $space->activeCategories()->income()->orderBy('name')->get();
        $recentAccountIds = $space->recentAccountIds(limit: 5);

        $accountRepaymentBreakdown = $receivable->payments
            ->where('status', 'posted')
            ->where('type', 'repayment')
            ->groupBy('destination_account_id')
            ->map(function ($group): object {
                $first = $group->first();

                return (object) [
                    'account' => $first->destinationAccount,
                    'account_name' => $first->destinationAccount?->name ?? 'Rekening',
                    'account_type' => $first->destinationAccount ? Account::labelForType($first->destinationAccount->type) : '-',
                    'principal_total' => round((float) $group->sum('principal_amount'), 2),
                    'interest_total' => round((float) $group->sum('interest_amount'), 2),
                    'count' => $group->count(),
                ];
            })
            ->values();

        return view('receivables.show', compact(
            'space',
            'now',
            'receivable',
            'liquidAccounts',
            'defaultRepayAccountId',
            'incomeCategories',
            'recentAccountIds',
            'accountRepaymentBreakdown'
        ));
    }

    public function edit(Receivable $receivable): View|RedirectResponse
    {
        Gate::authorize('update', $receivable);

        if ($receivable->isCancelled()) {
            return redirect()->route('receivables.show', $receivable)
                ->with('error', 'Piutang yang sudah dibatalkan tidak dapat diubah.');
        }

        $space = $receivable->space;
        $members = $space->customMembers()->active()->orderBy('name')->get();

        return view('receivables.edit', compact('space', 'receivable', 'members'));
    }

    public function update(UpdateReceivableRequest $request, Receivable $receivable): RedirectResponse
    {
        Gate::authorize('update', $receivable);

        $updated = $this->receivableService->updateReceivable($receivable, $request->user(), $request->validated());

        return redirect()->route('receivables.show', $updated)
            ->with('success', "Detail piutang '{$updated->title}' berhasil diperbarui.");
    }

    public function repay(RepayReceivableRequest $request, Receivable $receivable): RedirectResponse
    {
        Gate::authorize('update', $receivable);

        $payment = $this->receivableService->recordRepayment($receivable, $request->user(), $request->validated());
        $accountName = $payment->destinationAccount?->name ?? 'rekening tujuan';

        return redirect()->route('receivables.show', $receivable)
            ->with('success', 'Pengembalian sebesar Rp '.number_format($payment->total_received, 0, ',', '.')." berhasil dicatat ke {$accountName}.");
    }

    public function writeOff(WriteOffReceivableRequest $request, Receivable $receivable): RedirectResponse
    {
        Gate::authorize('update', $receivable);

        $payment = $this->receivableService->writeOffReceivable($receivable, $request->user(), $request->validated());

        return redirect()->route('receivables.show', $receivable)
            ->with('success', 'Sisa piutang sebesar Rp '.number_format($payment->principal_amount, 0, ',', '.').' berhasil dihapusbukukan.');
    }

    public function voidPayment(Request $request, Receivable $receivable, ReceivablePayment $payment): RedirectResponse
    {
        Gate::authorize('update', $receivable);

        if ((int) $payment->receivable_id !== (int) $receivable->id) {
            abort(404);
        }

        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->receivableService->voidPayment($payment, $request->user(), $request->input('reason'));

        return redirect()->route('receivables.show', $receivable)
            ->with('success', 'Catatan pengembalian berhasil dibatalkan dan sisa piutang telah dipulihkan.');
    }

    public function cancel(Request $request, Receivable $receivable): RedirectResponse
    {
        Gate::authorize('update', $receivable);

        $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->receivableService->cancelReceivable($receivable, $request->user(), $request->input('reason'));

        return redirect()->route('receivables.show', $receivable)
            ->with('success', 'Piutang berhasil dibatalkan dan transaksi kas terkait telah di-void.');
    }

    public function destroy(Receivable $receivable): RedirectResponse
    {
        Gate::authorize('delete', $receivable);

        $this->receivableService->deleteReceivable($receivable, request()->user());

        return redirect()->route('receivables.index')
            ->with('success', 'Piutang dibatalkan berhasil dihapus permanen.');
    }
}
