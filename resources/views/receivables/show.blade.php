<x-layouts.app title="Detail Piutang & Talangan">
    @php
        $remaining = $receivable->remainingAmount();
        $progress = $receivable->progressPercentage();
        $interestReceived = $receivable->totalInterestReceived();
        $isOverdue = $receivable->isOverdue($now);

        $orderedLiquidAccounts = collect($recentAccountIds)
            ->map(fn ($id) => $liquidAccounts->firstWhere('id', $id))
            ->filter()
            ->concat($liquidAccounts->whereNotIn('id', $recentAccountIds));

        $statusClasses = match ($receivable->status) {
            'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900',
            'partial' => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-900',
            'written_off' => 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-900 dark:text-slate-300 dark:border-slate-700',
            'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900',
            default => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900',
        };

        $hasRepayErrors = $errors->hasAny(['principal_amount', 'interest_amount', 'destination_account_id', 'interest_category_id', 'payment_date']);
        $hasWriteOffErrors = $errors->hasAny(['amount', 'write_off_date']);
    @endphp

    <!-- Top navigation & action bar -->
    <div class="mb-6 flex flex-col lg:flex-row lg:items-start justify-between gap-4">
        <div class="min-w-0">
            <x-back-link :href="route('receivables.index')" label="Kembali ke Piutang &amp; Talangan" />
            <div class="flex flex-wrap items-center gap-2.5 mt-2">
                <h1 class="font-serif text-2xl sm:text-3xl text-forest font-normal tracking-tight">
                    {{ $receivable->title }}
                </h1>
                <span class="px-2.5 py-1 rounded-md text-[11px] font-bold uppercase tracking-wider border {{ $statusClasses }}">
                    {{ $receivable->statusLabel() }}
                </span>
            </div>
            <p class="text-xs text-muted mt-1">
                Peminjam: <strong class="text-charcoal">{{ $receivable->borrower_name }}</strong>
                @if ($receivable->borrower_contact)
                    &bull; {{ $receivable->borrower_contact }}
                @endif
                &bull; Dicatat {{ $receivable->lent_date->translatedFormat('d F Y') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($receivable->canReceivePayment())
                <button
                    type="button"
                    onclick="openRepayModal()"
                    class="btn-arus-primary min-h-[44px] sm:min-h-[38px] cursor-pointer"
                >
                    + Catat Pengembalian
                </button>
                <button
                    type="button"
                    onclick="openWriteOffModal()"
                    class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] cursor-pointer"
                >
                    Ikhlaskan / Hapus Buku
                </button>
            @endif

            @if (! $receivable->isCancelled())
                <a href="{{ route('receivables.edit', $receivable) }}" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px]">
                    Ubah Detail
                </a>
            @endif

            @if ($receivable->canBeCancelled())
                <form
                    method="POST"
                    action="{{ route('receivables.cancel', $receivable) }}"
                    data-confirm-title="Batalkan Piutang Ini?"
                    data-confirm-message="Piutang ini belum menerima pelunasan. Pembatalan akan me-void transaksi pengeluaran/talangan kas awalnya dan mengembalikan saldo rekening sumber."
                    data-confirm-ok="Ya, Batalkan Piutang"
                    data-confirm-tone="danger"
                >
                    @csrf
                    <button type="submit" class="btn-arus-danger min-h-[44px] sm:min-h-[38px] cursor-pointer">
                        Batalkan
                    </button>
                </form>
            @elseif ($receivable->isCancelled())
                <form
                    method="POST"
                    action="{{ route('receivables.destroy', $receivable) }}"
                    data-confirm-title="Hapus Permanen Piutang"
                    data-confirm-message="Hapus catatan piutang yang sudah dibatalkan ini secara permanen?"
                    data-confirm-ok="Ya, Hapus Permanen"
                    data-confirm-tone="danger"
                >
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-arus-danger min-h-[44px] sm:min-h-[38px] cursor-pointer">
                        Hapus Permanen
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- Metric summary cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-metric-card
            label="POKOK PIUTANG"
            :value="'Rp ' . number_format($receivable->principal_amount, 0, ',', '.')"
            :sub="$receivable->sourceAccount ? 'Dari ' . $receivable->sourceAccount->name : 'Pencatatan historis'"
        />
        <x-metric-card
            label="SUDAH DIBAYAR"
            :value="'Rp ' . number_format($receivable->paid_amount, 0, ',', '.')"
            dark="green"
            :sub="$receivable->written_off_amount > 0 ? 'Diikhlaskan: Rp ' . number_format($receivable->written_off_amount, 0, ',', '.') : ($interestReceived > 0 ? 'Termasuk lebih/bunga: Rp ' . number_format($interestReceived, 0, ',', '.') : 'Pokok terkumpul')"
        />
        <x-metric-card
            label="SISA BELUM LUNAS"
            :value="'Rp ' . number_format($remaining, 0, ',', '.')"
            :dark="$isOverdue ? 'red' : ($receivable->isPaid() ? 'green' : null)"
            :sub="$receivable->statusLabel()"
        />
        <x-metric-card
            label="JATUH TEMPO"
            :value="$receivable->due_date ? $receivable->due_date->translatedFormat('d M Y') : 'Fleksibel'"
            :dark="$isOverdue ? 'red' : null"
            :sub="$receivable->dueStatusLabel($now)"
        />
    </div>

    <!-- Progress bar -->
    <div class="panel-card p-5 mb-6 space-y-2.5">
        <div class="flex items-center justify-between text-xs">
            <span class="font-bold text-charcoal">Progres Pelunasan Pokok</span>
            <span class="font-mono font-bold text-forest">{{ $progress }}%</span>
        </div>
        <div class="w-full h-2.5 rounded-full bg-cream border border-line/60 overflow-hidden">
            <div class="bg-forest h-2.5 rounded-full transition-all" style="width: {{ $progress }}%"></div>
        </div>
    </div>

    <!-- Accounting summary + cross-account breakdown -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="lg:col-span-2 panel-card p-5 space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-forest border-b border-line pb-2.5">
                Rincian Pencairan &amp; Dampak Laporan
            </h2>
            <div class="divide-y divide-line text-xs">
                <div class="py-2.5 flex justify-between items-center gap-3">
                    <span class="text-muted">Peminjam</span>
                    <span class="font-bold text-charcoal text-right">
                        {{ $receivable->borrower_name }}
                        @if ($receivable->member)
                            <span class="ml-1 px-1.5 py-0.5 rounded bg-forest-light text-forest text-[10px]">{{ $receivable->member->name }}</span>
                        @endif
                    </span>
                </div>
                <div class="py-2.5 flex justify-between items-center gap-3">
                    <span class="text-muted">Rekening Sumber Dana</span>
                    <span class="font-semibold text-charcoal text-right">
                        @if ($receivable->sourceAccount)
                            <a href="{{ route('accounts.show', $receivable->sourceAccount) }}" class="text-forest hover:underline font-bold">
                                {{ $receivable->sourceAccount->name }} ({{ $receivable->sourceAccount->typeLabel() }})
                            </a>
                        @else
                            Tidak memotong rekening kas (Historis)
                        @endif
                    </span>
                </div>
                <div class="py-2.5 flex justify-between items-center gap-3">
                    <span class="text-muted">Transaksi Pencairan Piutang</span>
                    <span class="text-right">
                        @if ($receivable->disbursementTransaction)
                            <a href="{{ route('transactions.show', $receivable->disbursementTransaction) }}" class="font-bold text-forest hover:underline">
                                Transaksi #{{ $receivable->disbursementTransaction->id }} ({{ strtoupper($receivable->disbursementTransaction->status) }})
                            </a>
                        @else
                            <span class="text-muted">Tanpa mutasi transaksi</span>
                        @endif
                    </span>
                </div>
                @if ($receivable->personal_expense_amount > 0)
                    <div class="py-2.5 flex justify-between items-center gap-3">
                        <span class="text-muted">Porsi Pengeluaran Pribadi (Split Bill)</span>
                        <span class="text-right font-mono font-bold text-charcoal">
                            <span class="privacy-balance" data-raw-value="Rp {{ number_format($receivable->personal_expense_amount, 0, ',', '.') }}">
                                Rp {{ number_format($receivable->personal_expense_amount, 0, ',', '.') }}
                            </span>
                            @if ($receivable->personalExpenseTransaction)
                                <a href="{{ route('transactions.show', $receivable->personalExpenseTransaction) }}" class="font-sans text-[11px] font-bold text-forest hover:underline ml-1.5">
                                    Lihat Transaksi
                                </a>
                            @endif
                        </span>
                    </div>
                @endif
                @if (! empty($receivable->notes))
                    <div class="py-2.5 flex flex-col gap-1">
                        <span class="text-muted">Catatan</span>
                        <p class="text-charcoal leading-relaxed m-0">{{ $receivable->notes }}</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="panel-card p-5 space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-forest border-b border-line pb-2.5">
                Pelunasan Masuk per Rekening
            </h2>
            @if ($accountRepaymentBreakdown->isEmpty())
                <p class="text-xs text-muted py-4 text-center">
                    Belum ada dana pengembalian masuk. Saat teman membayar, uang dapat diarahkan ke rekening mana saja.
                </p>
            @else
                <div class="space-y-2.5">
                    @foreach ($accountRepaymentBreakdown as $accSummary)
                        <div class="p-3 rounded-xl bg-cream/40 border border-line flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                @if ($accSummary->account)
                                    <a href="{{ route('accounts.show', $accSummary->account) }}" class="font-bold text-forest hover:underline truncate block">
                                        {{ $accSummary->account_name }}
                                    </a>
                                @else
                                    <span class="font-bold text-charcoal block truncate">{{ $accSummary->account_name }}</span>
                                @endif
                                <span class="text-[10px] text-muted">{{ $accSummary->account_type }} &bull; {{ $accSummary->count }}x bayar</span>
                            </div>
                            <div class="text-right font-mono shrink-0">
                                <span class="font-bold text-charcoal block privacy-balance" data-raw-value="Rp {{ number_format($accSummary->principal_total, 0, ',', '.') }}">
                                    Rp {{ number_format($accSummary->principal_total, 0, ',', '.') }}
                                </span>
                                @if ($accSummary->interest_total > 0)
                                    <span class="text-[10px] text-emerald-700 dark:text-emerald-300">
                                        +Rp {{ number_format($accSummary->interest_total, 0, ',', '.') }} lebih
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <!-- Payment History -->
    <div class="panel-card p-0 overflow-hidden">
        <div class="px-5 py-4 border-b border-line flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-charcoal">Riwayat Pengembalian &amp; Hapus Buku</h2>
                <p class="text-[11px] text-muted mt-0.5">
                    Setiap cicilan atau pelunasan terhubung ke mutasi kas rekening tujuan yang Anda pilih.
                </p>
            </div>
            @if ($receivable->canReceivePayment())
                <button type="button" onclick="openRepayModal()" class="btn-arus-primary text-xs min-h-[40px] sm:min-h-[34px] cursor-pointer">
                    + Catat Pengembalian
                </button>
            @endif
        </div>

        @if ($receivable->payments->isEmpty())
            <div class="p-8 text-center text-xs text-muted space-y-2">
                <p class="m-0">Belum ada catatan pengembalian atau hapus buku untuk piutang ini.</p>
            </div>
        @else
            <!-- Mobile Cards -->
            <div class="divide-y divide-line md:hidden">
                @foreach ($receivable->payments as $payment)
                    <div class="p-4 space-y-2.5 {{ $payment->isVoid() ? 'opacity-55' : '' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-xs text-charcoal">{{ $payment->typeLabel() }}</span>
                                    @if ($payment->isVoid())
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900">VOID</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900">POSTED</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-muted mt-0.5">
                                    {{ $payment->payment_date->format('d M Y') }}
                                    @if ($payment->destinationAccount)
                                        &bull; Masuk ke <strong>{{ $payment->destinationAccount->name }}</strong>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right font-mono">
                                <div class="font-bold text-sm text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($payment->principal_amount, 0, ',', '.') }}">
                                    Rp {{ number_format($payment->principal_amount, 0, ',', '.') }}
                                </div>
                                @if ($payment->interest_amount > 0)
                                    <div class="text-[10px] text-emerald-700 dark:text-emerald-300">
                                        +Rp {{ number_format($payment->interest_amount, 0, ',', '.') }} lebih
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($payment->notes)
                            <p class="text-[11px] text-muted m-0">{{ $payment->notes }}</p>
                        @endif

                        <div class="flex items-center justify-between gap-2 pt-1">
                            <div class="flex items-center gap-2 text-[11px]">
                                @if ($payment->transaction)
                                    <a href="{{ route('transactions.show', $payment->transaction) }}" class="text-forest font-semibold hover:underline">
                                        Mutasi Kas #{{ $payment->transaction->id }}
                                    </a>
                                @endif
                                @if ($payment->interestTransaction)
                                    <a href="{{ route('transactions.show', $payment->interestTransaction) }}" class="text-emerald-700 dark:text-emerald-300 font-semibold hover:underline">
                                        Pemasukan #{{ $payment->interestTransaction->id }}
                                    </a>
                                @endif
                            </div>

                            @if ($payment->isPosted())
                                <form
                                    method="POST"
                                    action="{{ route('receivables.payments.void', [$receivable, $payment]) }}"
                                    data-confirm-title="Batalkan Catatan Ini?"
                                    data-confirm-message="Pembatalan akan memulihkan sisa piutang dan me-void transaksi kas pada rekening tujuan."
                                    data-confirm-ok="Ya, Batalkan"
                                    data-confirm-tone="danger"
                                >
                                    @csrf
                                    <button type="submit" class="btn-arus-danger text-[11px] px-3 py-1.5 min-h-[40px] cursor-pointer">
                                        Batalkan
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-line bg-cream/40 text-muted uppercase font-bold text-[11px] tracking-wider">
                            <th class="py-3 px-5">Tanggal</th>
                            <th class="py-3 px-4">Jenis &amp; Rekening Masuk</th>
                            <th class="py-3 px-4">Transaksi Terkait</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Pokok</th>
                            <th class="py-3 px-4 text-right">Lebih/Bunga</th>
                            <th class="py-3 px-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($receivable->payments as $payment)
                            <tr class="hover:bg-cream/25 transition-colors {{ $payment->isVoid() ? 'opacity-55' : '' }}">
                                <td class="py-3.5 px-5 whitespace-nowrap font-medium text-charcoal">
                                    {{ $payment->payment_date->format('d M Y') }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-charcoal">{{ $payment->typeLabel() }}</div>
                                    <div class="text-[11px] text-muted mt-0.5">
                                        @if ($payment->destinationAccount)
                                            Masuk ke: <strong>{{ $payment->destinationAccount->name }}</strong>
                                        @else
                                            Penyesuaian saldo piutang (non-kas)
                                        @endif
                                        @if ($payment->notes)
                                            &bull; {{ $payment->notes }}
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap text-[11px]">
                                    <div class="flex flex-col gap-0.5">
                                        @if ($payment->transaction)
                                            <a href="{{ route('transactions.show', $payment->transaction) }}" class="text-forest font-semibold hover:underline">
                                                Mutasi Kas #{{ $payment->transaction->id }}
                                            </a>
                                        @endif
                                        @if ($payment->interestTransaction)
                                            <a href="{{ route('transactions.show', $payment->interestTransaction) }}" class="text-emerald-700 dark:text-emerald-300 font-semibold hover:underline">
                                                Pemasukan Bunga #{{ $payment->interestTransaction->id }}
                                            </a>
                                        @endif
                                        @if (! $payment->transaction && ! $payment->interestTransaction)
                                            <span class="text-muted">-</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if ($payment->isVoid())
                                        <x-badge variant="inactive">VOID</x-badge>
                                    @else
                                        <span class="text-forest font-bold text-[11px]">POSTED</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap text-right font-mono font-bold text-charcoal">
                                    <span class="privacy-balance" data-raw-value="Rp {{ number_format($payment->principal_amount, 0, ',', '.') }}">
                                        Rp {{ number_format($payment->principal_amount, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap text-right font-mono text-emerald-700 dark:text-emerald-300">
                                    {{ $payment->interest_amount > 0 ? 'Rp ' . number_format($payment->interest_amount, 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap text-right">
                                    @if ($payment->isPosted())
                                        <form
                                            method="POST"
                                            action="{{ route('receivables.payments.void', [$receivable, $payment]) }}"
                                            data-confirm-title="Batalkan Catatan Ini?"
                                            data-confirm-message="Pembatalan akan memulihkan sisa piutang dan me-void transaksi kas pada rekening tujuan."
                                            data-confirm-ok="Ya, Batalkan"
                                            data-confirm-tone="danger"
                                        >
                                            @csrf
                                            <button type="submit" class="btn-arus-danger text-[11px] px-3 py-1.5 min-h-[32px] cursor-pointer">
                                                Batalkan (Void)
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[11px] text-muted">Sudah Void</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- Modal Catat Pengembalian -->
    <div
        id="repayModal"
        class="{{ $hasRepayErrors ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-labelledby="repayModalTitle"
        onclick="if (event.target === this) closeRepayModal()"
    >
        <div class="panel-card w-full max-w-lg p-5 sm:p-6 space-y-4 my-auto shadow-xl">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                <div>
                    <h2 id="repayModalTitle" class="font-serif text-lg text-forest font-normal">
                        Catat Pengembalian Piutang
                    </h2>
                    <p class="text-xs text-muted mt-0.5">
                        Sisa saat ini: <strong class="font-mono text-charcoal">Rp {{ number_format($remaining, 0, ',', '.') }}</strong>
                    </p>
                </div>
                <button
                    type="button"
                    onclick="closeRepayModal()"
                    class="w-9 h-9 rounded-lg border border-line bg-panel text-muted hover:text-charcoal flex items-center justify-center cursor-pointer"
                    aria-label="Tutup modal pengembalian"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" action="{{ route('receivables.repay', $receivable) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="request_key" id="repayRequestKey" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-900 text-[11px] text-sky-900 dark:text-sky-200 leading-relaxed">
                    Anda bebas memilih rekening penerima dana yang berbeda dari rekening sumber awal. Pokok kembali menambah saldo tanpa dihitung sebagai Pemasukan.
                </div>

                <div>
                    <label for="destination_account_id" class="block text-xs font-bold text-charcoal mb-1">
                        Rekening Tujuan Dana Masuk <span class="text-red">*</span>
                    </label>
                    <select name="destination_account_id" id="destination_account_id" class="field-select w-full min-h-[44px] @error('destination_account_id') has-error @enderror" required>
                        @foreach ($orderedLiquidAccounts as $acc)
                            <option value="{{ $acc->id }}" @selected((int) old('destination_account_id', $defaultRepayAccountId) === $acc->id)>
                                {{ $acc->name }} ({{ $acc->typeLabel() }}) - Saldo: Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }}
                            </option>
                        @endforeach
                    </select>
                    @error('destination_account_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label for="repay_principal_amount" class="block text-xs font-bold text-charcoal">
                            Nominal Pokok Kembali (Rp) <span class="text-red">*</span>
                        </label>
                        @if ($remaining > 0)
                            <div class="flex items-center gap-1.5 text-[11px]">
                                <button type="button" onclick="fillRepayPrincipal({{ (int) round($remaining) }})" class="px-2 py-0.5 rounded bg-forest-light text-forest font-bold cursor-pointer hover:underline">
                                    Lunas Penuh
                                </button>
                                @if ($remaining >= 2)
                                    <button type="button" onclick="fillRepayPrincipal({{ (int) floor($remaining / 2) }})" class="px-2 py-0.5 rounded bg-cream border border-line text-charcoal font-semibold cursor-pointer hover:bg-panel">
                                        50%
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>
                    <input
                        type="text"
                        inputmode="numeric"
                        name="principal_amount"
                        id="repay_principal_amount"
                        value="{{ old('principal_amount', (int) round($remaining)) }}"
                        class="field-input money-input w-full min-h-[44px] font-mono @error('principal_amount') has-error @enderror"
                        required
                    >
                    @error('principal_amount')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="repay_interest_amount" class="block text-xs font-bold text-charcoal mb-1">
                            Lebih / Tip / Bunga (Opsional)
                        </label>
                        <input
                            type="text"
                            inputmode="numeric"
                            name="interest_amount"
                            id="repay_interest_amount"
                            value="{{ old('interest_amount', '') }}"
                            placeholder="0"
                            class="field-input money-input w-full min-h-[44px] font-mono @error('interest_amount') has-error @enderror"
                        >
                        @error('interest_amount')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="repay_interest_category_id" class="block text-xs font-bold text-charcoal mb-1">
                            Kategori Kelebihan (Jika Ada)
                        </label>
                        <select name="interest_category_id" id="repay_interest_category_id" class="field-select w-full min-h-[44px]">
                            <option value="">-- Kategori default --</option>
                            @foreach ($incomeCategories as $cat)
                                <option value="{{ $cat->id }}" @selected((int) old('interest_category_id') === $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="repay_payment_date" class="block text-xs font-bold text-charcoal mb-1">
                            Tanggal Terima <span class="text-red">*</span>
                        </label>
                        <input
                            type="date"
                            name="payment_date"
                            id="repay_payment_date"
                            value="{{ old('payment_date', $now->toDateString()) }}"
                            class="field-input w-full min-h-[44px]"
                            required
                        >
                    </div>

                    <div>
                        <label for="repay_payment_time" class="block text-xs font-bold text-charcoal mb-1">
                            Jam (Opsional)
                        </label>
                        <input
                            type="time"
                            name="payment_time"
                            id="repay_payment_time"
                            value="{{ old('payment_time', $now->format('H:i')) }}"
                            class="field-input w-full min-h-[44px]"
                        >
                    </div>
                </div>

                <div>
                    <label for="repay_notes" class="block text-xs font-bold text-charcoal mb-1">
                        Catatan Pengembalian (Opsional)
                    </label>
                    <input
                        type="text"
                        name="notes"
                        id="repay_notes"
                        value="{{ old('notes') }}"
                        placeholder="Contoh: Ditransfer ke GoPay / tunai"
                        class="field-input w-full min-h-[44px] text-xs"
                        maxlength="1000"
                    >
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-line">
                    <button type="button" onclick="closeRepayModal()" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] justify-center">
                        Batal
                    </button>
                    <button type="submit" class="btn-arus-primary min-h-[44px] sm:min-h-[38px] justify-center">
                        Simpan Pengembalian
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Hapus Buku / Ikhlaskan -->
    <div
        id="writeOffModal"
        class="{{ $hasWriteOffErrors ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-labelledby="writeOffModalTitle"
        onclick="if (event.target === this) closeWriteOffModal()"
    >
        <div class="panel-card w-full max-w-md p-5 sm:p-6 space-y-4 my-auto shadow-xl">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                <div>
                    <h2 id="writeOffModalTitle" class="font-serif text-lg text-charcoal font-normal">
                        Ikhlaskan / Hapus Buku Piutang
                    </h2>
                    <p class="text-xs text-muted mt-0.5">
                        Sisa piutang: <strong class="font-mono text-charcoal">Rp {{ number_format($remaining, 0, ',', '.') }}</strong>
                    </p>
                </div>
                <button
                    type="button"
                    onclick="closeWriteOffModal()"
                    class="w-9 h-9 rounded-lg border border-line bg-panel text-muted hover:text-charcoal flex items-center justify-center cursor-pointer"
                    aria-label="Tutup modal hapus buku"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" action="{{ route('receivables.write-off', $receivable) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 text-[11px] text-amber-900 dark:text-amber-200 leading-relaxed">
                    Saldo kas Anda tidak dipotong ulang saat hapus buku karena dana sudah keluar saat piutang dicairkan. Tindakan ini menutup tagihan piutang dan mengurangi nilai aset piutang di laporan Kekayaan Bersih.
                </div>

                <div>
                    <label for="write_off_amount" class="block text-xs font-bold text-charcoal mb-1">
                        Nominal Diikhlaskan (Rp) <span class="text-red">*</span>
                    </label>
                    <input
                        type="text"
                        inputmode="numeric"
                        name="amount"
                        id="write_off_amount"
                        value="{{ old('amount', (int) round($remaining)) }}"
                        class="field-input money-input w-full min-h-[44px] font-mono @error('amount') has-error @enderror"
                        required
                    >
                    @error('amount')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="write_off_date" class="block text-xs font-bold text-charcoal mb-1">
                        Tanggal Hapus Buku <span class="text-red">*</span>
                    </label>
                    <input
                        type="date"
                        name="write_off_date"
                        id="write_off_date"
                        value="{{ old('write_off_date', $now->toDateString()) }}"
                        class="field-input w-full min-h-[44px]"
                        required
                    >
                </div>

                <div>
                    <label for="write_off_notes" class="block text-xs font-bold text-charcoal mb-1">
                        Alasan / Catatan (Opsional)
                    </label>
                    <input
                        type="text"
                        name="notes"
                        id="write_off_notes"
                        value="{{ old('notes') }}"
                        placeholder="Contoh: Digratiskan / teman sedang kesulitan"
                        class="field-input w-full min-h-[44px] text-xs"
                        maxlength="1000"
                    >
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-line">
                    <button type="button" onclick="closeWriteOffModal()" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] justify-center">
                        Batal
                    </button>
                    <button type="submit" class="btn-arus-danger-solid min-h-[44px] sm:min-h-[38px] justify-center">
                        Konfirmasi Hapus Buku
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        let lastFocusedShowModal = null;

        function fillRepayPrincipal(val) {
            const el = document.getElementById('repay_principal_amount');
            if (el) el.value = String(val);
        }

        function openRepayModal() {
            const modal = document.getElementById('repayModal');
            if (!modal) return;
            lastFocusedShowModal = document.activeElement;
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => document.getElementById('destination_account_id')?.focus(), 30);
        }

        function closeRepayModal() {
            const modal = document.getElementById('repayModal');
            if (!modal || modal.classList.contains('hidden')) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
            lastFocusedShowModal?.focus?.();
        }

        function openWriteOffModal() {
            const modal = document.getElementById('writeOffModal');
            if (!modal) return;
            lastFocusedShowModal = document.activeElement;
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => document.getElementById('write_off_amount')?.focus(), 30);
        }

        function closeWriteOffModal() {
            const modal = document.getElementById('writeOffModal');
            if (!modal || modal.classList.contains('hidden')) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
            lastFocusedShowModal?.focus?.();
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeRepayModal();
                closeWriteOffModal();
            }
        });
    </script>
    @endpush
</x-layouts.app>
