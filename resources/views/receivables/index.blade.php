<x-layouts.app title="Piutang & Talangan">
    @php
        $orderedLiquidAccounts = collect($recentAccountIds)
            ->map(fn ($id) => $liquidAccounts->firstWhere('id', $id))
            ->filter()
            ->concat($liquidAccounts->whereNotIn('id', $recentAccountIds));

        $tabs = [
            'active' => ['label' => 'Aktif', 'count' => $activeCount],
            'settled' => ['label' => 'Selesai', 'count' => $settledCount],
            'cancelled' => ['label' => 'Dibatalkan', 'count' => $cancelledCount],
            'all' => ['label' => 'Semua', 'count' => $allReceivables->count()],
        ];
        $hasActiveFilter = $search !== '' || $borrowerFilter !== '';
    @endphp

    <!-- Header halaman -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="font-serif text-2xl sm:text-3xl text-forest font-normal tracking-tight">
                Piutang &amp; Talangan
            </h1>
            <p class="text-xs text-muted mt-1 leading-relaxed">
                Catat pinjaman ke teman dan talangan patungan tanpa merusak laporan pemasukan/pengeluaran, serta terima pelunasan ke rekening mana saja.
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
            <a href="{{ route('receivables.create') }}" class="btn-arus-primary min-h-[44px] sm:min-h-[38px] justify-center w-full sm:w-auto">
                + Catat Piutang Baru
            </a>
        </div>
    </div>

    <!-- Banner jatuh tempo -->
    @if ($overdueReceivables->isNotEmpty() || $dueSoonReceivables->isNotEmpty())
        <div class="mb-6 space-y-2.5">
            @if ($overdueReceivables->isNotEmpty())
                <div class="p-4 rounded-xl border border-rose-300 dark:border-rose-900 bg-rose-50 dark:bg-rose-950/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3" role="status">
                    <div class="flex items-start gap-3">
                        <span class="w-7 h-7 rounded-lg bg-rose-600 text-white text-xs font-bold flex items-center justify-center shrink-0">!</span>
                        <div class="text-xs">
                            <p class="font-bold text-rose-900 dark:text-rose-200 m-0">
                                {{ $overdueReceivables->count() }} piutang telah melewati estimasi tanggal kembali
                            </p>
                            <p class="text-rose-800 dark:text-rose-300 mt-0.5 m-0">
                                Total sisa lewat jatuh tempo:
                                <span class="font-mono font-bold privacy-balance" data-raw-value="Rp {{ number_format($overdueTotal, 0, ',', '.') }}">Rp {{ number_format($overdueTotal, 0, ',', '.') }}</span>
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('receivables.show', $overdueReceivables->first()) }}" class="btn-arus-secondary text-xs min-h-[40px] sm:min-h-[34px] shrink-0 justify-center">
                        Lihat Piutang
                    </a>
                </div>
            @endif

            @if ($dueSoonReceivables->isNotEmpty())
                <div class="p-3.5 rounded-xl border border-amber-300 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/30 text-xs text-amber-900 dark:text-amber-200">
                    <strong>Pengingat:</strong> {{ $dueSoonReceivables->count() }} piutang akan jatuh tempo dalam 3 hari ke depan.
                </div>
            @endif
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <x-metric-card
            label="TOTAL PIUTANG AKTIF"
            :value="'Rp ' . number_format($activeTotalRemaining, 0, ',', '.')"
            :sub="$activeCount . ' catatan belum lunas'"
        />
        <x-metric-card
            label="SUDAH DIKEMBALIKAN"
            :value="'Rp ' . number_format($totalRecoveredPrincipal, 0, ',', '.')"
            dark="green"
            sub="Pokok kembali lintas rekening"
        />
        <x-metric-card
            label="LEWAT JATUH TEMPO"
            :value="'Rp ' . number_format($overdueTotal, 0, ',', '.')"
            :dark="$overdueTotal > 0 ? 'red' : null"
            :sub="$overdueReceivables->count() . ' catatan lewat tempo'"
        />
        <x-metric-card
            label="PIUTANG SELESAI"
            :value="$settledCount . ' Catatan'"
            sub="Lunas atau diikhlaskan"
        />
    </div>

    <!-- Ringkasan per peminjam (jika ada aktif) -->
    @if ($borrowerSummaries->isNotEmpty())
        <div class="panel-card p-4 sm:p-5 mb-6">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h2 class="text-xs font-bold uppercase tracking-wider text-muted">Ringkasan per Peminjam</h2>
                @if ($borrowerFilter !== '')
                    <a href="{{ route('receivables.index', ['tab' => $tab, 'search' => $search]) }}" class="text-xs font-semibold text-forest hover:underline">
                        Tampilkan Semua Peminjam
                    </a>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($borrowerSummaries as $summary)
                    @php
                        $isSelectedBorrower = mb_strtolower($borrowerFilter) === mb_strtolower($summary->borrower_name);
                    @endphp
                    <a
                        href="{{ route('receivables.index', ['tab' => 'active', 'borrower' => $isSelectedBorrower ? null : $summary->borrower_name, 'search' => $search ?: null]) }}"
                        class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border text-xs transition min-h-[40px] {{ $isSelectedBorrower ? 'bg-forest text-white border-forest' : 'bg-cream/50 border-line text-charcoal hover:border-forest/50' }}"
                    >
                        <span class="font-bold">{{ $summary->borrower_name }}</span>
                        <span class="font-mono text-[11px] opacity-90 privacy-balance" data-raw-value="Rp {{ number_format($summary->remaining, 0, ',', '.') }}">
                            Rp {{ number_format($summary->remaining, 0, ',', '.') }}
                        </span>
                        @if ($summary->has_overdue)
                            <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-rose-600 text-white">Telat</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Tabs + Search bar -->
    <div class="panel-card p-4 mb-6 space-y-3.5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0" role="tablist" aria-label="Filter status piutang">
                @foreach ($tabs as $tabKey => $tabMeta)
                    <a
                        href="{{ route('receivables.index', array_filter(['tab' => $tabKey, 'search' => $search ?: null, 'borrower' => $borrowerFilter ?: null])) }}"
                        role="tab"
                        aria-selected="{{ $tab === $tabKey ? 'true' : 'false' }}"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold whitespace-nowrap inline-flex items-center gap-1.5 border transition min-h-[40px] {{ $tab === $tabKey ? 'bg-forest text-white border-forest' : 'bg-panel border-line text-charcoal hover:bg-cream' }}"
                    >
                        <span>{{ $tabMeta['label'] }}</span>
                        <span class="text-[10px] font-mono px-1.5 py-0.2 rounded {{ $tab === $tabKey ? 'bg-white/20 text-white' : 'bg-cream text-muted border border-line' }}">
                            {{ $tabMeta['count'] }}
                        </span>
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('receivables.index') }}" class="flex items-center gap-2 w-full lg:w-auto">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if ($borrowerFilter !== '')
                    <input type="hidden" name="borrower" value="{{ $borrowerFilter }}">
                @endif
                <label for="receivableSearchInput" class="sr-only">Cari peminjam atau keperluan</label>
                <input
                    type="search"
                    name="search"
                    id="receivableSearchInput"
                    value="{{ $search }}"
                    placeholder="Cari nama teman atau keperluan..."
                    class="field-input flex-1 lg:w-64 min-h-[44px] sm:min-h-[38px] text-xs"
                >
                <button type="submit" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] px-3.5 text-xs shrink-0">
                    Cari
                </button>
                @if ($hasActiveFilter)
                    <a href="{{ route('receivables.index', ['tab' => $tab]) }}" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] px-3 text-xs shrink-0">
                        Reset
                    </a>
                @endif
            </form>
        </div>
    </div>

    <!-- Listing -->
    @if ($allReceivables->isEmpty())
        <div class="panel-card p-8 sm:p-12 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-forest-light text-forest flex items-center justify-center mx-auto">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
            </div>
            <h2 class="font-serif text-lg text-charcoal font-normal">Belum Ada Piutang atau Talangan</h2>
            <p class="text-xs text-muted max-w-md mx-auto leading-relaxed">
                Saat meminjamkan uang atau menalangi teman, catat di sini agar saldo rekening sumber terpantau dan laporan pengeluaran bulanan tetap akurat meski pelunasannya masuk ke rekening lain.
            </p>
            <div class="pt-2">
                <a href="{{ route('receivables.create') }}" class="btn-arus-primary inline-flex min-h-[44px] items-center">
                    + Catat Piutang Pertama
                </a>
            </div>
        </div>
    @elseif ($receivables->isEmpty())
        <div class="panel-card p-8 text-center space-y-3">
            <h2 class="font-serif text-lg text-charcoal font-normal">Tidak Ada Data di Tab Ini</h2>
            <p class="text-xs text-muted max-w-md mx-auto">
                Tidak ada piutang yang cocok dengan status atau kata kunci pencarian saat ini.
            </p>
            <div class="pt-1 flex justify-center gap-2">
                <a href="{{ route('receivables.index', ['tab' => 'all']) }}" class="btn-arus-secondary text-xs min-h-[40px]">
                    Lihat Semua Status
                </a>
            </div>
        </div>
    @else
        <!-- Mobile Cards -->
        <div class="space-y-3.5 md:hidden">
            @foreach ($receivables as $rec)
                @php
                    $remaining = $rec->remainingAmount();
                    $progress = $rec->progressPercentage();
                    $isOverdue = $rec->isOverdue($now);
                    $statusClasses = match ($rec->status) {
                        'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900',
                        'partial' => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-900',
                        'written_off' => 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-900 dark:text-slate-300 dark:border-slate-700',
                        'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900',
                        default => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900',
                    };
                @endphp
                <div class="panel-card p-4 space-y-3 {{ $rec->isCancelled() ? 'opacity-65' : '' }}">
                    <div class="flex items-start justify-between gap-2.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-bold text-sm text-charcoal">{{ $rec->borrower_name }}</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider border {{ $statusClasses }}">
                                    {{ $rec->statusLabel() }}
                                </span>
                                @if ($isOverdue)
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-600 text-white">
                                        {{ $rec->dueStatusLabel($now) }}
                                    </span>
                                @endif
                            </div>
                            <a href="{{ route('receivables.show', $rec) }}" class="font-bold text-sm text-forest hover:underline block mt-1">
                                {{ $rec->title }}
                            </a>
                            <div class="text-[11px] text-muted mt-0.5">
                                {{ $rec->lent_date->format('d M Y') }} &bull;
                                {{ $rec->sourceAccount ? 'Dari ' . $rec->sourceAccount->name : 'Tanpa mutasi kas' }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[10px] uppercase font-bold text-muted">Sisa</div>
                            <div class="font-mono font-bold text-sm text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($remaining, 0, ',', '.') }}">
                                Rp {{ number_format($remaining, 0, ',', '.') }}
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between text-[11px] text-muted mb-1">
                            <span>Terkumpul {{ $progress }}%</span>
                            <span class="font-mono privacy-balance" data-raw-value="Pokok Rp {{ number_format($rec->principal_amount, 0, ',', '.') }}">
                                Pokok Rp {{ number_format($rec->principal_amount, 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-cream border border-line/60 overflow-hidden">
                            <div class="bg-forest h-1.5 rounded-full" style="width: {{ $progress }}%"></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        @if ($rec->canReceivePayment())
                            <button
                                type="button"
                                onclick="openQuickRepayModal(this)"
                                data-rec-id="{{ $rec->id }}"
                                data-rec-url="{{ route('receivables.repay', $rec) }}"
                                data-rec-borrower="{{ $rec->borrower_name }}"
                                data-rec-title="{{ $rec->title }}"
                                data-rec-remaining="{{ (int) round($remaining) }}"
                                data-rec-default-account="{{ $rec->sourceAccount && in_array($rec->sourceAccount->type, ['bank', 'e-wallet', 'cash', 'investment'], true) && ! $rec->sourceAccount->isArchived() ? $rec->sourceAccount->id : ($orderedLiquidAccounts->first()?->id ?? '') }}"
                                class="btn-arus-primary flex-1 min-h-[44px] justify-center text-xs cursor-pointer"
                            >
                                Terima Bayar
                            </button>
                        @endif
                        <a href="{{ route('receivables.show', $rec) }}" class="btn-arus-secondary {{ $rec->canReceivePayment() ? '' : 'w-full' }} min-h-[44px] justify-center text-xs px-4">
                            Detail
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block panel-card p-0 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-line bg-cream/40 text-muted uppercase font-bold text-[11px] tracking-wider">
                            <th class="py-3.5 px-5">Peminjam &amp; Keperluan</th>
                            <th class="py-3.5 px-4">Tgl Pinjam &amp; Asal</th>
                            <th class="py-3.5 px-4">Status &amp; Tempo</th>
                            <th class="py-3.5 px-4 text-right">Pokok &amp; Terkumpul</th>
                            <th class="py-3.5 px-4 text-right">Sisa Piutang</th>
                            <th class="py-3.5 px-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($receivables as $rec)
                            @php
                                $remaining = $rec->remainingAmount();
                                $progress = $rec->progressPercentage();
                                $isOverdue = $rec->isOverdue($now);
                                $statusClasses = match ($rec->status) {
                                    'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900',
                                    'partial' => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-900',
                                    'written_off' => 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-900 dark:text-slate-300 dark:border-slate-700',
                                    'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900',
                                };
                            @endphp
                            <tr class="hover:bg-cream/30 transition-colors {{ $rec->isCancelled() ? 'opacity-60' : '' }}">
                                <td class="py-4 px-5">
                                    <div class="font-bold text-sm text-charcoal">
                                        <a href="{{ route('receivables.show', $rec) }}" class="hover:text-forest hover:underline">
                                            {{ $rec->borrower_name }}
                                        </a>
                                    </div>
                                    <div class="text-xs text-muted mt-0.5">{{ $rec->title }}</div>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <div class="font-medium text-charcoal">{{ $rec->lent_date->format('d M Y') }}</div>
                                    <div class="text-[11px] text-muted mt-0.5">
                                        {{ $rec->sourceAccount ? $rec->sourceAccount->name : 'Historis (non-kas)' }}
                                    </div>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider border {{ $statusClasses }}">
                                        {{ $rec->statusLabel() }}
                                    </span>
                                    <div class="text-[11px] mt-1 {{ $isOverdue ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-muted' }}">
                                        {{ $rec->dueStatusLabel($now) }}
                                    </div>
                                </td>
                                <td class="py-4 px-4 text-right whitespace-nowrap font-mono">
                                    <div class="font-semibold text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($rec->principal_amount, 0, ',', '.') }}">
                                        Rp {{ number_format($rec->principal_amount, 0, ',', '.') }}
                                    </div>
                                    <div class="text-[11px] text-muted mt-0.5">
                                        Masuk {{ $progress }}%
                                    </div>
                                </td>
                                <td class="py-4 px-4 text-right whitespace-nowrap font-mono font-bold text-sm {{ $remaining > 0 ? ($isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-charcoal') : 'text-emerald-700 dark:text-emerald-300' }}">
                                    <span class="privacy-balance" data-raw-value="Rp {{ number_format($remaining, 0, ',', '.') }}">
                                        Rp {{ number_format($remaining, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td class="py-4 px-5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        @if ($rec->canReceivePayment())
                                            <button
                                                type="button"
                                                onclick="openQuickRepayModal(this)"
                                                data-rec-id="{{ $rec->id }}"
                                                data-rec-url="{{ route('receivables.repay', $rec) }}"
                                                data-rec-borrower="{{ $rec->borrower_name }}"
                                                data-rec-title="{{ $rec->title }}"
                                                data-rec-remaining="{{ (int) round($remaining) }}"
                                                data-rec-default-account="{{ $rec->sourceAccount && in_array($rec->sourceAccount->type, ['bank', 'e-wallet', 'cash', 'investment'], true) && ! $rec->sourceAccount->isArchived() ? $rec->sourceAccount->id : ($orderedLiquidAccounts->first()?->id ?? '') }}"
                                                class="btn-arus-primary text-[11px] px-3 py-1.5 min-h-[34px] cursor-pointer"
                                            >
                                                Terima Bayar
                                            </button>
                                        @endif
                                        <a href="{{ route('receivables.show', $rec) }}" class="btn-arus-secondary text-[11px] px-3 py-1.5 min-h-[34px]">
                                            Detail
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($receivables->hasPages())
            <div class="mt-5">
                {{ $receivables->links() }}
            </div>
        @endif
    @endif

    <!-- Quick Repay Modal (Lintas Rekening) -->
    <div
        id="quickRepayModal"
        class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-labelledby="quickRepayTitle"
        onclick="if (event.target === this) closeQuickRepayModal()"
    >
        <div class="panel-card w-full max-w-lg p-5 sm:p-6 space-y-4 my-auto shadow-xl">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                <div>
                    <h2 id="quickRepayTitle" class="font-serif text-lg text-forest font-normal">
                        Catat Pengembalian Piutang
                    </h2>
                    <p id="quickRepaySubtitle" class="text-xs text-muted mt-0.5"></p>
                </div>
                <button
                    type="button"
                    onclick="closeQuickRepayModal()"
                    class="w-9 h-9 rounded-lg border border-line bg-panel text-muted hover:text-charcoal flex items-center justify-center cursor-pointer"
                    aria-label="Tutup modal"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" action="" id="quickRepayForm" class="space-y-4">
                @csrf
                <input type="hidden" name="request_key" id="quickRepayRequestKey" value="">

                <div class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-900 text-[11px] text-sky-900 dark:text-sky-200 leading-relaxed">
                    <strong>Masuk ke rekening berbeda?</strong> Pilih rekening atau dompet yang menerima transfer di bawah. Saldo rekening tujuan otomatis bertambah tanpa dihitung sebagai Pemasukan.
                </div>

                <div>
                    <label for="quick_destination_account_id" class="block text-xs font-bold text-charcoal mb-1">
                        Rekening Tujuan Dana Masuk <span class="text-red">*</span>
                    </label>
                    <select name="destination_account_id" id="quick_destination_account_id" class="field-select w-full min-h-[44px]" required>
                        @foreach ($orderedLiquidAccounts as $acc)
                            <option value="{{ $acc->id }}">
                                {{ $acc->name }} ({{ $acc->typeLabel() }}) - Saldo: Rp {{ number_format($acc->currentBalance(), 0, ',', '.') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="quick_principal_amount" class="block text-xs font-bold text-charcoal mb-1">
                            Nominal Pokok Kembali (Rp) <span class="text-red">*</span>
                        </label>
                        <input
                            type="text"
                            inputmode="numeric"
                            name="principal_amount"
                            id="quick_principal_amount"
                            class="field-input money-input w-full min-h-[44px] font-mono"
                            required
                        >
                    </div>

                    <div>
                        <label for="quick_interest_amount" class="block text-xs font-bold text-charcoal mb-1">
                            Lebih / Tip / Bunga (Opsional)
                        </label>
                        <input
                            type="text"
                            inputmode="numeric"
                            name="interest_amount"
                            id="quick_interest_amount"
                            placeholder="0"
                            class="field-input money-input w-full min-h-[44px] font-mono"
                        >
                        <p class="text-[10px] text-muted mt-1">Jika diisi, tercatat sebagai Pemasukan.</p>
                    </div>
                </div>

                <div id="quickInterestCategoryWrapper" class="hidden">
                    <label for="quick_interest_category_id" class="block text-xs font-bold text-charcoal mb-1">
                        Kategori Pemasukan Tambahan
                    </label>
                    <select name="interest_category_id" id="quick_interest_category_id" class="field-select w-full min-h-[44px]">
                        <option value="">-- Gunakan kategori default --</option>
                        @foreach ($incomeCategories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="quick_payment_date" class="block text-xs font-bold text-charcoal mb-1">
                            Tanggal Terima <span class="text-red">*</span>
                        </label>
                        <input
                            type="date"
                            name="payment_date"
                            id="quick_payment_date"
                            value="{{ $now->toDateString() }}"
                            class="field-input w-full min-h-[44px]"
                            required
                        >
                    </div>
                    <div>
                        <label for="quick_payment_time" class="block text-xs font-bold text-charcoal mb-1">
                            Jam (Opsional)
                        </label>
                        <input
                            type="time"
                            name="payment_time"
                            id="quick_payment_time"
                            value="{{ $now->format('H:i') }}"
                            class="field-input w-full min-h-[44px]"
                        >
                    </div>
                </div>

                <div>
                    <label for="quick_notes" class="block text-xs font-bold text-charcoal mb-1">
                        Catatan (Opsional)
                    </label>
                    <input
                        type="text"
                        name="notes"
                        id="quick_notes"
                        placeholder="Contoh: Transfer via QRIS / bayar bertahap"
                        class="field-input w-full min-h-[44px] text-xs"
                        maxlength="1000"
                    >
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-line">
                    <button type="button" onclick="closeQuickRepayModal()" class="btn-arus-secondary min-h-[44px] sm:min-h-[38px] justify-center">
                        Batal
                    </button>
                    <button type="submit" class="btn-arus-primary min-h-[44px] sm:min-h-[38px] justify-center">
                        Simpan Pengembalian
                    </button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        let lastFocusedBeforeQuickRepay = null;

        function generateReqUuid() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }
            return 'req-' + Date.now() + '-' + Math.random().toString(16).slice(2);
        }

        function openQuickRepayModal(btn) {
            const modal = document.getElementById('quickRepayModal');
            const form = document.getElementById('quickRepayForm');
            const subtitle = document.getElementById('quickRepaySubtitle');
            const principalInput = document.getElementById('quick_principal_amount');
            const interestInput = document.getElementById('quick_interest_amount');
            const accountSelect = document.getElementById('quick_destination_account_id');
            const reqKeyInput = document.getElementById('quickRepayRequestKey');

            if (!modal || !form) return;

            lastFocusedBeforeQuickRepay = document.activeElement;
            form.action = btn.getAttribute('data-rec-url') || '';
            if (subtitle) {
                subtitle.textContent = (btn.getAttribute('data-rec-borrower') || '') + ': ' + (btn.getAttribute('data-rec-title') || '');
            }
            if (principalInput) {
                principalInput.value = btn.getAttribute('data-rec-remaining') || '';
            }
            if (interestInput) {
                interestInput.value = '';
            }
            if (reqKeyInput) {
                reqKeyInput.value = generateReqUuid();
            }

            const defaultAcc = btn.getAttribute('data-rec-default-account');
            if (accountSelect && defaultAcc) {
                accountSelect.value = defaultAcc;
            }

            document.getElementById('quickInterestCategoryWrapper')?.classList.add('hidden');
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
            setTimeout(() => accountSelect?.focus(), 30);
        }

        function closeQuickRepayModal() {
            const modal = document.getElementById('quickRepayModal');
            if (!modal || modal.classList.contains('hidden')) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
            if (lastFocusedBeforeQuickRepay && typeof lastFocusedBeforeQuickRepay.focus === 'function') {
                lastFocusedBeforeQuickRepay.focus();
            }
        }

        document.getElementById('quick_interest_amount')?.addEventListener('input', (e) => {
            const val = parseInt(String(e.target.value || '').replace(/[^\d]/g, ''), 10) || 0;
            document.getElementById('quickInterestCategoryWrapper')?.classList.toggle('hidden', val <= 0);
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeQuickRepayModal();
            }
        });
    </script>
    @endpush
</x-layouts.app>
