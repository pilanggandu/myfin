<x-layouts.app title="Dashboard">
    @php
        $hour = (int) now()->format('H');
        if ($hour >= 5 && $hour < 11) {
            $greeting = 'Selamat Pagi';
        } elseif ($hour >= 11 && $hour < 15) {
            $greeting = 'Selamat Siang';
        } elseif ($hour >= 15 && $hour < 18) {
            $greeting = 'Selamat Sore';
        } else {
            $greeting = 'Selamat Malam';
        }

        $budgetProgress = $totalBudgetLimit > 0 ? min(100, (int) round(($totalBudgetSpent / $totalBudgetLimit) * 100)) : 0;
        $budgetPercentRaw = $totalBudgetLimit > 0 ? round(($totalBudgetSpent / $totalBudgetLimit) * 100) : 0;
        $timelineInflowCount = collect($timelineEvents)->where('flow', 'in')->count();
        $timelineOutflowCount = collect($timelineEvents)->where('flow', 'out')->count();
        $decDashLimit = fmod((float) $totalCreditLimit, 1.0) == 0.0 ? 0 : 2;
        $decDashLiab = fmod((float) $totalCreditLiability, 1.0) == 0.0 ? 0 : 2;
        $decDashAvail = fmod((float) $totalAvailableCredit, 1.0) == 0.0 ? 0 : 2;
        $shortPlanCoverage = $totalBalance - $shortPlanActiveTotal;
    @endphp

    <section data-privacy-scope="dashboard-metrics" class="privacy-scope grid grid-cols-1 xl:grid-cols-12 gap-5">
        <div class="xl:col-span-7 arus-hero-ledger p-5 sm:p-7 flex flex-col justify-between gap-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-[#CBE6DA] m-0">
                        {{ $space?->name }} ({{ $space?->isPersonal() ? 'Personal' : 'Bersama' }}) &middot; {{ now()->translatedFormat('F Y') }}
                    </p>
                    <h1 class="font-serif text-2xl sm:text-[28px] font-normal text-white leading-tight mt-1">
                        {{ $greeting }}, {{ $user->name }}
                    </h1>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-white/20 bg-white/10 text-[11px] font-semibold text-white">
                        <span class="w-1.5 h-1.5 rounded-full {{ $netCashFlow >= 0 ? 'bg-emerald-300' : 'bg-rose-300' }}" aria-hidden="true"></span>
                        {{ $netCashFlow >= 0 ? 'Kondisi: Surplus' : 'Kondisi: Defisit' }}
                    </span>
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this, '[data-privacy-scope=\'dashboard-metrics\']')"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] sm:min-w-0 sm:min-h-0 sm:h-8 sm:px-2.5 rounded-lg border border-white/25 bg-white/10 hover:bg-white/20 text-white transition inline-flex items-center justify-center gap-1.5 cursor-pointer text-xs font-medium shrink-0"
                        title="Sembunyikan / Tampilkan Saldo Ringkasan"
                        aria-label="Sembunyikan atau tampilkan saldo ringkasan"
                    >
                        <span class="privacy-toggle-icon"></span>
                        <span class="privacy-toggle-text hidden sm:inline">Sembunyikan</span>
                    </button>
                </div>
            </div>

            <div class="space-y-1.5">
                <span class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-[#CBE6DA]">
                    Total Saldo Tersedia
                </span>
                <div class="font-serif text-[clamp(1.9rem,3.6vw,2.75rem)] font-normal text-white leading-none tracking-tight tabular-nums break-words">
                    <span class="privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalBalance, 0, ',', '.') }}">
                        Rp {{ number_format($totalBalance, 0, ',', '.') }}
                    </span>
                </div>
                <p class="text-xs text-[#CBE6DA] m-0 pt-1">
                    Terakumulasi dari {{ $accounts->count() }} rekening aktif terdaftar
                </p>
            </div>

            <div class="pt-4 border-t border-white/15 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        type="button"
                        onclick="openQuickTransactionModal()"
                        class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-lg bg-[#FAF9F5] text-[#124834] hover:bg-white font-semibold text-xs inline-flex items-center justify-center gap-1.5 transition cursor-pointer"
                    >
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Catat Cepat</span>
                    </button>

                    <a
                        href="{{ route('transactions.create', ['return_to' => route('dashboard')]) }}"
                        class="min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-lg border border-white/25 bg-white/10 hover:bg-white/20 text-white font-semibold text-xs inline-flex items-center justify-center gap-1.5 transition"
                    >
                        <span>+ Transaksi Baru</span>
                    </a>
                </div>

                @if (($overdueScheduleCount ?? 0) > 0)
                    <a
                        href="#dashboard-timeline"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-900/70 border border-rose-300/40 text-xs font-semibold text-white hover:bg-rose-900 transition"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                        <span>{{ $overdueScheduleCount }} Jadwal Jatuh Tempo</span>
                    </a>
                @endif
            </div>
        </div>

        <div class="xl:col-span-5 panel-card p-0 overflow-hidden flex flex-col justify-between">
            <div class="px-5 py-3.5 border-b border-line flex items-center justify-between gap-2">
                <h2 class="text-xs font-bold uppercase tracking-[0.05em] text-muted m-0">
                    Arus Kas Bulan Ini
                </h2>
                <a href="{{ route('reports.index') }}" class="text-xs font-semibold text-forest hover:underline">
                    Laporan lengkap
                </a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 divide-line flex-1">
                <div class="p-4 sm:p-5 sm:border-r sm:border-b border-line flex flex-col justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Pemasukan</span>
                    <div class="text-lg sm:text-xl font-bold text-forest tabular-nums break-words">
                        <span class="privacy-balance" data-raw-value="{{ 'Rp ' . number_format($monthlyIncome, 0, ',', '.') }}">
                            Rp {{ number_format($monthlyIncome, 0, ',', '.') }}
                        </span>
                    </div>
                    <span class="text-xs text-muted">Periode {{ now()->translatedFormat('M Y') }}</span>
                </div>

                <div class="p-4 sm:p-5 sm:border-b border-line flex flex-col justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Pengeluaran</span>
                    <div class="text-lg sm:text-xl font-bold text-charcoal tabular-nums break-words">
                        <span class="privacy-balance" data-raw-value="{{ 'Rp ' . number_format($monthlyExpense, 0, ',', '.') }}">
                            Rp {{ number_format($monthlyExpense, 0, ',', '.') }}
                        </span>
                    </div>
                    <span class="text-xs text-muted">Periode {{ now()->translatedFormat('M Y') }}</span>
                </div>

                <div class="p-4 sm:p-5 sm:border-r border-line flex flex-col justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Arus Kas Bersih</span>
                    <div class="text-lg sm:text-xl font-bold tabular-nums break-words {{ $netCashFlow >= 0 ? 'text-forest' : 'text-red' }}">
                        <span class="privacy-balance" data-raw-value="{{ ($netCashFlow >= 0 ? '+' : '') . 'Rp ' . number_format($netCashFlow, 0, ',', '.') }}">
                            {{ ($netCashFlow >= 0 ? '+' : '') . 'Rp ' . number_format($netCashFlow, 0, ',', '.') }}
                        </span>
                    </div>
                    <span class="text-xs text-muted">{{ $netCashFlow >= 0 ? 'Surplus kas periode ini' : 'Defisit kas periode ini' }}</span>
                </div>

                <div class="p-4 sm:p-5 flex flex-col justify-between gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Sisa Anggaran</span>
                        @if ($totalBudgetLimit > 0)
                            <span class="text-[11px] font-bold tabular-nums {{ $budgetPercentRaw > 100 ? 'text-red' : 'text-forest' }}">
                                {{ $budgetPercentRaw }}%
                            </span>
                        @endif
                    </div>
                    <div class="text-lg sm:text-xl font-bold text-charcoal tabular-nums break-words">
                        <span class="privacy-balance" data-raw-value="{{ 'Rp ' . number_format($budgetRemaining, 0, ',', '.') }}">
                            Rp {{ number_format($budgetRemaining, 0, ',', '.') }}
                        </span>
                    </div>
                    <div class="space-y-1.5">
                        @if ($totalBudgetLimit > 0)
                            <div class="segmented-progress" aria-hidden="true">
                                @php
                                    $totalBars = 16;
                                    $activeBars = (int) round(($budgetProgress / 100) * $totalBars);
                                @endphp
                                @for ($i = 0; $i < $totalBars; $i++)
                                    <span class="segmented-bar {{ $i < $activeBars ? 'active' : '' }}"></span>
                                @endfor
                            </div>
                        @endif
                        <span class="block text-xs text-muted">
                            @if ($totalBudgetLimit > 0)
                                Dari batas <span class="privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalBudgetLimit, 0, ',', '.') }}">Rp {{ number_format($totalBudgetLimit, 0, ',', '.') }}</span>
                            @else
                                Anggaran belum diatur
                            @endif
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7">
            <div class="panel-card p-0 overflow-hidden h-full flex flex-col justify-between" data-privacy-scope="dashboard-recent-tx">
                <div>
                    <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <h2 class="text-sm font-bold text-charcoal truncate m-0">Transaksi Terkini</h2>
                            @if ($recentTransactions->isNotEmpty())
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-cream text-muted border border-line shrink-0">
                                    {{ $recentTransactions->count() }}
                                </span>
                            @endif
                        </div>

                        <div class="flex items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                onclick="toggleCardPrivacy(this)"
                                class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 -my-2 lg:my-0 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                                title="Sembunyikan / Tampilkan Nominal Transaksi Terkini"
                                aria-label="Sembunyikan atau tampilkan nominal transaksi terkini"
                            >
                                <span class="privacy-toggle-icon"></span>
                            </button>
                            <a href="{{ route('transactions.index') }}" class="text-xs font-semibold text-forest hover:underline min-h-[40px] sm:min-h-0 inline-flex items-center">
                                Lihat semua
                            </a>
                        </div>
                    </div>

                    <div class="divide-y divide-line">
                        @forelse ($recentTransactions as $tx)
                            @php
                                $accEntry = $tx->entries->first();
                                $accName = $accEntry?->account?->name ?? 'Kas Utama';
                                $amount = $tx->totalAmount();
                                $txBadgeLabel = match($tx->type) {
                                    'income' => 'Masuk',
                                    'expense' => 'Keluar',
                                    'transfer' => 'Transfer',
                                    'credit_payment' => 'Kredit',
                                    'refund' => 'Refund',
                                    'receivable_disbursement' => 'Piutang',
                                    'receivable_repayment' => 'Pelunasan',
                                    default => $tx->type,
                                };
                                $txBadgeClasses = match(true) {
                                    $tx->type === 'income' || ($tx->type === 'refund' && $tx->isExpenseRefund()) => 'bg-forest-light text-forest border-forest/20',
                                    $tx->type === 'expense' || ($tx->type === 'refund' && ! $tx->isExpenseRefund()) => 'bg-rose-50 text-red border-rose-200 dark:bg-rose-950/40 dark:border-rose-900',
                                    $tx->type === 'receivable_disbursement' => 'bg-ochre-soft text-ochre border-ochre/25',
                                    default => 'bg-cream text-charcoal border-line',
                                };
                                $txPrefix = match(true) {
                                    $tx->type === 'income' || $tx->type === 'receivable_repayment' || ($tx->type === 'refund' && $tx->isExpenseRefund()) => '+',
                                    $tx->type === 'expense' || $tx->type === 'receivable_disbursement' || $tx->type === 'refund' => '-',
                                    default => '⇄ ',
                                };
                                $txAmountClasses = match(true) {
                                    $tx->isVoid() => 'line-through text-muted',
                                    $tx->type === 'income' || $tx->type === 'receivable_repayment' => 'text-forest',
                                    $tx->type === 'expense' || $tx->type === 'receivable_disbursement' => 'text-red',
                                    default => 'text-charcoal',
                                };
                            @endphp
                            <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between hover:bg-surface transition gap-1.5 sm:gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('transactions.show', $tx) }}" class="text-[13px] font-semibold text-charcoal hover:text-forest truncate">
                                            {{ $tx->description ?: ($tx->category?->name ?? 'Transaksi Kas') }}
                                        </a>
                                        @if ($tx->isVoid())
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 font-semibold uppercase shrink-0">
                                                Batal
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-muted flex items-center flex-wrap gap-x-1.5 gap-y-0.5 mt-0.5">
                                        <span>{{ $tx->transaction_date->format('d M Y') }}</span>
                                        <span aria-hidden="true">&middot;</span>
                                        <span class="truncate">{{ $accName }}</span>
                                        @if ($tx->category)
                                            <span aria-hidden="true">&middot;</span>
                                            <span class="truncate text-charcoal/85">{{ $tx->category->name }}</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center justify-between sm:justify-end gap-2.5 shrink-0">
                                    <span class="px-2 py-0.5 rounded-md text-[10.5px] font-semibold border {{ $txBadgeClasses }}">
                                        {{ $txBadgeLabel }}
                                    </span>
                                    <span class="text-[13px] font-bold font-mono tabular-nums privacy-balance {{ $txAmountClasses }}" data-raw-value="{{ $txPrefix . 'Rp ' . number_format($amount, 0, ',', '.') }}">
                                        {{ $txPrefix . 'Rp ' . number_format($amount, 0, ',', '.') }}
                                    </span>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-muted space-y-3">
                                <p class="m-0">Belum ada transaksi tercatat pada ruang ini. Catat pemasukan atau pengeluaran pertama Anda untuk melihat alur kas.</p>
                                <div>
                                    <button type="button" onclick="openQuickTransactionModal()" class="btn-arus-primary text-xs">
                                        Catat Transaksi Pertama
                                    </button>
                                </div>
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="px-5 py-3 bg-surface border-t border-line text-xs text-muted flex items-center justify-between">
                    <span>Menampilkan {{ $recentTransactions->count() }} transaksi terakhir</span>
                    <a href="{{ route('transactions.create', ['return_to' => route('dashboard')]) }}" class="text-forest font-semibold hover:underline">
                        + Tambah Transaksi
                    </a>
                </div>
            </div>
        </div>

        <div class="lg:col-span-5">
            <div class="panel-card p-0 overflow-hidden h-full flex flex-col justify-between" data-privacy-scope="dashboard-accounts">
                <div>
                    <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-charcoal truncate m-0">Rekening &amp; Wallet</h2>

                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                onclick="toggleCardPrivacy(this)"
                                class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 -my-2 lg:my-0 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                                title="Sembunyikan / Tampilkan Saldo Rekening & Dompet"
                                aria-label="Sembunyikan atau tampilkan saldo rekening"
                            >
                                <span class="privacy-toggle-icon"></span>
                            </button>
                            <a href="{{ route('accounts.create') }}" class="min-h-[38px] sm:min-h-0 sm:h-7 px-3 sm:px-2.5 text-xs font-semibold rounded-md bg-forest text-white hover:bg-forest-hover transition inline-flex items-center">
                                + Tambah
                            </a>
                        </div>
                    </div>

                    <div class="divide-y divide-line">
                        @forelse ($accounts as $acc)
                            @php
                                $accBal = $acc->currentBalance();
                                $availableLimit = $acc->availableLimit();
                            @endphp
                            <div class="px-5 py-3.5 flex flex-col min-[420px]:flex-row min-[420px]:items-center justify-between hover:bg-surface transition gap-2 sm:gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="w-9 h-9 rounded-lg bg-forest-light text-forest border border-forest/15 flex items-center justify-center flex-shrink-0">
                                        @include('accounts.partials._type-icon', ['type' => $acc->type])
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <a href="{{ route('accounts.show', $acc) }}" class="text-[13px] font-semibold text-charcoal hover:text-forest truncate">
                                                {{ $acc->name }}
                                            </a>
                                            @if ($acc->usesCreditLimit() && $availableLimit !== null)
                                                <span class="text-[10px] font-semibold text-forest bg-forest-light border border-forest/20 px-1.5 py-0.5 rounded">
                                                    Sisa Limit
                                                </span>
                                            @elseif ($acc->isLoan())
                                                <span class="text-[10px] font-semibold text-ochre bg-ochre-soft border border-ochre/25 px-1.5 py-0.5 rounded">
                                                    Kewajiban
                                                </span>
                                            @endif
                                        </div>
                                        <span class="text-[11px] text-muted block uppercase">
                                            @if ($acc->isCreditCard())
                                                Kartu Kredit {{ $acc->account_number ? '· ' . $acc->account_number : '' }}
                                            @elseif ($acc->isLoan())
                                                Pinjaman {{ $acc->account_number ? '· ' . $acc->account_number : '' }}
                                            @else
                                                {{ $acc->type }} {{ $acc->account_number ? '· ' . $acc->account_number : '' }}
                                            @endif
                                        </span>
                                    </div>
                                </div>

                                <div class="text-left min-[420px]:text-right pl-12 min-[420px]:pl-0 shrink-0">
                                    @if ($acc->usesCreditLimit() && $availableLimit !== null)
                                        <span class="text-[13px] font-bold font-mono text-forest block privacy-balance" data-raw-value="{{ 'Rp ' . number_format($availableLimit, 0, ',', '.') }}">
                                            Rp {{ number_format($availableLimit, 0, ',', '.') }}
                                        </span>
                                        <div class="text-[11px] text-muted block">
                                            Terpakai: <span class="privacy-balance font-mono" data-raw-value="{{ 'Rp ' . number_format($acc->liabilityAmount(), 0, ',', '.') }}">Rp {{ number_format($acc->liabilityAmount(), 0, ',', '.') }}</span> &middot;
                                            <a href="{{ route('accounts.show', $acc) }}" class="text-forest font-medium hover:underline">
                                                Mutasi
                                            </a>
                                        </div>
                                    @elseif ($acc->isLoan())
                                        <span class="text-[13px] font-bold font-mono text-charcoal block privacy-balance" data-raw-value="{{ 'Rp ' . number_format(abs($accBal), 0, ',', '.') }}">
                                            Rp {{ number_format(abs($accBal), 0, ',', '.') }}
                                        </span>
                                        <div class="text-[11px] text-muted block">
                                            Sisa Hutang &middot;
                                            <a href="{{ route('accounts.show', $acc) }}" class="text-forest font-medium hover:underline">
                                                Mutasi
                                            </a>
                                        </div>
                                    @else
                                        <span class="text-[13px] font-bold font-mono {{ $accBal < 0 ? 'text-red' : ($accBal > 0 ? 'text-forest' : 'text-charcoal') }} block privacy-balance" data-raw-value="{{ 'Rp ' . number_format($accBal, 0, ',', '.') }}">
                                            Rp {{ number_format($accBal, 0, ',', '.') }}
                                        </span>
                                        <a href="{{ route('accounts.show', $acc) }}" class="text-[11px] text-forest font-medium hover:underline">
                                            Mutasi
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-muted space-y-3">
                                <p class="m-0">Belum ada rekening kas atau bank terdaftar pada ruang ini.</p>
                                <div>
                                    <a href="{{ route('accounts.create') }}" class="btn-arus-primary text-xs">
                                        + Tambah Rekening Pertama
                                    </a>
                                </div>
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="px-5 py-3 bg-surface border-t border-line text-xs text-muted flex items-center justify-between">
                    <span>Total Saldo Terdaftar</span>
                    <strong class="font-mono {{ $totalBalance >= 0 ? 'text-forest' : 'text-red' }} privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalBalance, 0, ',', '.') }}">
                        Rp {{ number_format($totalBalance, 0, ',', '.') }}
                    </strong>
                </div>
            </div>
        </div>
    </section>

    <section id="dashboard-timeline" class="panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-timeline">
        <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center flex-wrap gap-2 min-w-0">
                <h2 class="text-sm font-bold text-charcoal m-0">Timeline 30 Hari Mendatang &amp; Jatuh Tempo</h2>
                @if (!empty($timelineEvents))
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-cream text-muted border border-line shrink-0">
                        {{ count($timelineEvents) }}
                    </span>
                @endif
                @if (($overdueScheduleCount ?? 0) > 0)
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 border border-rose-300 dark:border-rose-800">
                        {{ $overdueScheduleCount }} Jatuh Tempo
                    </span>
                @endif
            </div>

            <div class="flex items-center flex-wrap gap-2 shrink-0">
                @if (!empty($timelineEvents))
                    <div class="inline-flex rounded-lg p-0.5 bg-cream border border-line text-xs font-semibold" role="tablist">
                        <button type="button" onclick="filterTimelineEvents('all', this)" class="timeline-filter-btn px-2.5 py-1 rounded-md bg-forest text-white transition cursor-pointer">Semua ({{ count($timelineEvents) }})</button>
                        @if (($overdueScheduleCount ?? 0) > 0)
                            <button type="button" id="timelineBtnOverdue" onclick="filterTimelineEvents('overdue', this)" class="timeline-filter-btn px-2.5 py-1 rounded-md text-red font-bold hover:bg-rose-100 dark:hover:bg-rose-950/50 transition cursor-pointer">
                                Jatuh Tempo ({{ $overdueScheduleCount }})
                            </button>
                        @endif
                        <button type="button" onclick="filterTimelineEvents('in', this)" class="timeline-filter-btn px-2.5 py-1 rounded-md text-muted hover:text-charcoal transition cursor-pointer">Masuk ({{ $timelineInflowCount }})</button>
                        <button type="button" onclick="filterTimelineEvents('out', this)" class="timeline-filter-btn px-2.5 py-1 rounded-md text-muted hover:text-charcoal transition cursor-pointer">Keluar ({{ $timelineOutflowCount }})</button>
                    </div>
                @endif

                <button
                    type="button"
                    onclick="toggleCardPrivacy(this)"
                    class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                    title="Sembunyikan / Tampilkan Nominal Timeline"
                    aria-label="Sembunyikan atau tampilkan nominal timeline"
                >
                    <span class="privacy-toggle-icon"></span>
                </button>
                <a href="{{ route('projections.index', ['horizon' => 30]) }}" class="text-xs font-semibold text-forest hover:underline min-h-[40px] sm:min-h-0 inline-flex items-center">
                    Proyeksi
                </a>
            </div>
        </div>

        @if (($overdueScheduleCount ?? 0) > 0)
            <div class="px-5 py-3 bg-rose-50 dark:bg-rose-950/40 border-b border-rose-200 dark:border-rose-900/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2.5 text-rose-800 dark:text-rose-200">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                    <span>
                        <strong>Jadwal Sudah Jatuh Tempo:</strong> Terdapat <strong>{{ $overdueScheduleCount }} jadwal/transaksi</strong> yang telah melewati tanggal jatuh tempo dan belum diselesaikan.
                    </span>
                </div>
                <button type="button" onclick="filterTimelineEvents('overdue', document.getElementById('timelineBtnOverdue'))" class="font-bold text-rose-800 dark:text-rose-200 hover:underline shrink-0 text-left sm:text-right cursor-pointer">
                    Tampilkan Yang Jatuh Tempo
                </button>
            </div>
        @endif

        @if (!empty($timelineProjection))
            @php
                $totInflows = $timelineProjection['total_inflows'] ?? 0;
                $totOutflows = $timelineProjection['total_outflows'] ?? 0;
                $netChange = $timelineProjection['net_change'] ?? 0;
                $isDeficitRisk = $timelineProjection['is_deficit_risk'] ?? false;
                $deficitDate = $timelineProjection['deficit_date'] ?? null;
                $maxDeficit = $timelineProjection['max_deficit_amount'] ?? 0;
            @endphp

            @if ($isDeficitRisk && $deficitDate)
                <div class="px-5 py-3 bg-ochre-soft border-b border-ochre/30 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2.5 text-ochre">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                        <span>
                            <strong>Perhatian Saldo:</strong> Diproyeksikan terjadi defisit kas pada <strong>{{ \Carbon\Carbon::parse($deficitDate)->translatedFormat('d M Y') }}</strong> (potensi minus <span class="font-mono font-bold privacy-balance" data-raw-value="Rp {{ number_format($maxDeficit, 0, ',', '.') }}">Rp {{ number_format($maxDeficit, 0, ',', '.') }}</span>).
                        </span>
                    </div>
                    <a href="{{ route('projections.index', ['horizon' => 30]) }}" class="font-bold text-ochre hover:underline shrink-0 text-left sm:text-right">
                        Cek Proyeksi
                    </a>
                </div>
            @endif

            <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-line border-b border-line bg-surface">
                <div class="px-4 py-3">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Total Event</span>
                    <span class="text-sm font-bold text-charcoal block mt-0.5 tabular-nums">
                        {{ count($timelineEvents) }} Transaksi
                    </span>
                </div>
                <div class="px-4 py-3">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Estimasi Masuk</span>
                    <span class="text-sm font-bold font-mono text-forest block mt-0.5 privacy-balance" data-raw-value="{{ '+Rp ' . number_format($totInflows, 0, ',', '.') }}">
                        +Rp {{ number_format($totInflows, 0, ',', '.') }}
                    </span>
                </div>
                <div class="px-4 py-3">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Estimasi Keluar</span>
                    <span class="text-sm font-bold font-mono text-red block mt-0.5 privacy-balance" data-raw-value="{{ '-Rp ' . number_format($totOutflows, 0, ',', '.') }}">
                        -Rp {{ number_format($totOutflows, 0, ',', '.') }}
                    </span>
                </div>
                <div class="px-4 py-3">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.04em] text-muted">Perubahan Bersih</span>
                    <span class="text-sm font-bold font-mono {{ $netChange >= 0 ? 'text-forest' : 'text-red' }} block mt-0.5 privacy-balance" data-raw-value="{{ ($netChange >= 0 ? '+' : '') . 'Rp ' . number_format($netChange, 0, ',', '.') }}">
                        {{ ($netChange >= 0 ? '+' : '') . 'Rp ' . number_format($netChange, 0, ',', '.') }}
                    </span>
                </div>
            </div>
        @endif

        <div class="divide-y divide-line" id="timelineEventsContainer">
            @forelse ($timelineEvents as $idx => $evt)
                @php
                    $eventDate = \Carbon\Carbon::parse($evt['date'])->startOfDay();
                    $diffDays = (int) $now->copy()->startOfDay()->diffInDays($eventDate, false);
                    $isItemOverdue = !empty($evt['is_overdue']) || $diffDays < 0;

                    if ($isItemOverdue) {
                        $relativeLabel = 'Lewat ' . abs($diffDays) . ' hr (Jatuh Tempo)';
                        $relativeClass = 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 font-bold border border-rose-300 dark:border-rose-800';
                    } elseif ($diffDays === 0) {
                        $relativeLabel = 'Hari Ini';
                        $relativeClass = 'bg-ochre-soft text-ochre border border-ochre/25';
                    } elseif ($diffDays === 1) {
                        $relativeLabel = 'Besok';
                        $relativeClass = 'bg-forest-light text-forest border border-forest/20';
                    } elseif ($diffDays === 2) {
                        $relativeLabel = 'Lusa';
                        $relativeClass = 'bg-cream text-charcoal border border-line';
                    } else {
                        $relativeLabel = $diffDays . ' hr lagi';
                        $relativeClass = 'bg-cream text-muted border border-line';
                    }

                    $badgeTheme = match($evt['source_type']) {
                        'planned_income' => 'bg-forest-light text-forest border border-forest/20',
                        'installment' => 'bg-ochre-soft text-ochre border border-ochre/25',
                        default => ($evt['flow'] === 'in' ? 'bg-forest-light text-forest border border-forest/20' : 'bg-cream text-charcoal border border-line'),
                    };

                    $isOverflow = $idx >= 6;
                @endphp
                <div
                    class="timeline-event-row px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 transition {{ $isOverflow ? 'timeline-event-overflow hidden' : '' }} {{ $isItemOverdue ? 'bg-rose-50/60 dark:bg-rose-950/20 hover:bg-rose-50 dark:hover:bg-rose-950/35' : 'hover:bg-surface' }}"
                    data-flow="{{ $evt['flow'] }}"
                    data-is-overdue="{{ $isItemOverdue ? 'true' : 'false' }}"
                >
                    <div class="flex items-start sm:items-center gap-3 min-w-0 flex-1">
                        <div class="flex items-center gap-2 shrink-0">
                            <div class="w-11 text-center py-1 px-1 rounded-md bg-panel border {{ $isItemOverdue ? 'border-rose-300 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/50' : 'border-line' }} shrink-0">
                                <span class="block text-xs font-bold tabular-nums {{ $isItemOverdue ? 'text-red' : 'text-charcoal' }} leading-none">{{ $eventDate->format('d') }}</span>
                                <span class="block text-[10px] font-semibold text-muted uppercase leading-tight mt-0.5">{{ $eventDate->translatedFormat('M') }}</span>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold shrink-0 {{ $relativeClass }}">
                                {{ $relativeLabel }}
                            </span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                @if ($isItemOverdue)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-red text-white uppercase shrink-0">
                                        Sudah Jatuh Tempo
                                    </span>
                                @endif
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold shrink-0 {{ $badgeTheme }}">
                                    {{ $evt['source_label'] }}
                                </span>
                                @if (!empty($evt['detail_url']))
                                    <a href="{{ $evt['detail_url'] }}" class="text-[13px] font-semibold text-charcoal hover:text-forest truncate">
                                        {{ $evt['title'] }}
                                    </a>
                                @else
                                    <span class="text-[13px] font-semibold text-charcoal truncate">
                                        {{ $evt['title'] }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-muted flex items-center flex-wrap gap-x-1.5 gap-y-0.5 mt-0.5">
                                <span>{{ $evt['day_name'] }}, {{ $evt['date_formatted'] }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span class="truncate">{{ $evt['category_name'] }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span class="truncate">{{ $evt['account_name'] }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between sm:justify-end gap-3 text-left sm:text-right shrink-0 pl-14 sm:pl-0">
                        <div class="sm:text-right">
                            @if ($evt['flow'] === 'in')
                                <span class="text-[13px] font-bold font-mono text-forest block privacy-balance" data-raw-value="{{ '+Rp ' . number_format($evt['amount'], 0, ',', '.') }}">
                                    +Rp {{ number_format($evt['amount'], 0, ',', '.') }}
                                </span>
                            @else
                                <span class="text-[13px] font-bold font-mono text-red block privacy-balance" data-raw-value="{{ '-Rp ' . number_format($evt['amount'], 0, ',', '.') }}">
                                    -Rp {{ number_format($evt['amount'], 0, ',', '.') }}
                                </span>
                            @endif
                            <div class="text-[11px] text-muted font-mono flex items-center gap-1 sm:justify-end mt-0.5">
                                <span>Proyeksi:</span>
                                <span class="privacy-balance font-semibold {{ $evt['is_negative'] ? 'text-red font-bold' : 'text-charcoal' }}" data-raw-value="{{ 'Rp ' . number_format($evt['running_balance'], 0, ',', '.') }}">
                                    Rp {{ number_format($evt['running_balance'], 0, ',', '.') }}
                                </span>
                                @if ($evt['is_negative'])
                                    <span class="text-[10px] font-bold text-red uppercase">Defisit</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs text-muted space-y-3">
                    <div class="w-10 h-10 mx-auto rounded-lg bg-cream border border-line flex items-center justify-center text-forest" aria-hidden="true">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 9v7.5" />
                        </svg>
                    </div>
                    <div class="font-bold text-charcoal text-sm">Tidak Ada Event Terjadwal</div>
                    <p class="max-w-md mx-auto text-muted m-0">
                        Belum ada transaksi berulang, cicilan tempo, atau rencana pemasukan dalam 30 hari ke depan.
                    </p>
                    <div class="flex items-center justify-center gap-2 flex-wrap pt-1">
                        <a href="{{ route('recurring.create') }}" class="btn-arus-secondary text-xs">
                            + Jadwal Rutin
                        </a>
                        <a href="{{ route('projections.index', ['tab' => 'planned_incomes']) }}" class="btn-arus-primary text-xs">
                            + Rencana Pemasukan
                        </a>
                    </div>
                </div>
            @endforelse

            <div id="timelineEmptyFilter" class="p-6 text-center text-xs text-muted hidden">
                Tidak ada event yang sesuai dengan filter yang dipilih.
            </div>
        </div>

        @if (count($timelineEvents) > 6)
            <div id="timelineExpandWrapper" class="px-5 py-3 bg-surface border-t border-line flex items-center justify-between text-xs">
                <button type="button" onclick="toggleTimelineExpand()" id="timelineExpandBtn" class="font-semibold text-forest hover:underline cursor-pointer inline-flex items-center gap-1">
                    <span>Tampilkan {{ count($timelineEvents) - 6 }} Event Lainnya</span>
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                </button>
                <a href="{{ route('projections.index', ['horizon' => 30]) }}" class="text-muted hover:text-charcoal transition">
                    Selengkapnya di Proyeksi
                </a>
            </div>
        @elseif (!empty($timelineEvents))
            <div class="px-5 py-3 bg-surface border-t border-line flex items-center justify-between text-xs text-muted">
                <span>Menampilkan seluruh {{ count($timelineEvents) }} jadwal &amp; event</span>
                <a href="{{ route('projections.index', ['horizon' => 30]) }}" class="text-forest font-semibold hover:underline">
                    Buka Halaman Proyeksi
                </a>
            </div>
        @endif
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-6 panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-recurring">
            <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-charcoal m-0">Jadwal &amp; Tagihan Berulang</h2>
                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this)"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                        title="Sembunyikan / Tampilkan Nominal Tagihan Berulang"
                        aria-label="Sembunyikan atau tampilkan nominal tagihan berulang"
                    >
                        <span class="privacy-toggle-icon"></span>
                    </button>
                    <a href="{{ route('recurring.index') }}" class="text-xs font-semibold text-forest hover:underline">
                        Kelola
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-3 divide-x divide-line border-b border-line bg-surface text-center">
                <div class="p-3">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Terlambat</span>
                    <span class="text-base font-bold tabular-nums {{ ($recurringSummary['overdue_count'] ?? 0) > 0 ? 'text-red' : 'text-charcoal' }}">
                        {{ $recurringSummary['overdue_count'] ?? 0 }}
                    </span>
                </div>
                <div class="p-3">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Hari Ini</span>
                    <span class="text-base font-bold tabular-nums {{ ($recurringSummary['due_today_count'] ?? 0) > 0 ? 'text-ochre' : 'text-charcoal' }}">
                        {{ $recurringSummary['due_today_count'] ?? 0 }}
                    </span>
                </div>
                <div class="p-3">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Mendatang</span>
                    <span class="text-base font-bold tabular-nums text-charcoal">
                        {{ $recurringSummary['upcoming_count'] ?? 0 }}
                    </span>
                </div>
            </div>

            <div class="divide-y divide-line">
                @php
                    $recItems = collect($recurringSummary['items'] ?? [])->take(4);
                @endphp
                @forelse ($recItems as $item)
                    <div class="px-5 py-3 flex items-center justify-between gap-3 text-xs hover:bg-surface transition">
                        <div class="min-w-0">
                            <span class="font-semibold text-charcoal block truncate text-[13px]">{{ $item['name'] }}</span>
                            <span class="text-[11px] text-muted block mt-0.5">Jatuh Tempo: {{ \Carbon\Carbon::parse($item['due_date'])->format('d M Y') }}</span>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <span class="font-mono font-bold block text-[13px] privacy-balance" data-raw-value="{{ 'Rp ' . number_format($item['amount'], 0, ',', '.') }}">
                                Rp {{ number_format($item['amount'], 0, ',', '.') }}
                            </span>
                            <span class="inline-block mt-0.5 text-[10px] px-1.5 py-0.5 rounded font-semibold {{ $item['status'] === 'overdue' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : ($item['status'] === 'due_today' ? 'bg-ochre-soft text-ochre' : 'bg-cream text-muted') }}">
                                {{ $item['status'] === 'overdue' ? 'Terlambat' : ($item['status'] === 'due_today' ? 'Hari Ini' : 'Mendatang') }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="p-7 text-center text-xs text-muted">
                        Tidak ada tagihan atau jadwal berulang yang aktif.
                    </div>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-6 panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-budgets">
            <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-charcoal truncate m-0">Kontrol Anggaran Bulan Ini</h2>

                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this)"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                        title="Sembunyikan / Tampilkan Nominal Anggaran"
                        aria-label="Sembunyikan atau tampilkan nominal anggaran"
                    >
                        <span class="privacy-toggle-icon"></span>
                    </button>
                    <a href="{{ route('budgets.index') }}" class="text-xs font-semibold text-forest hover:underline">
                        Rincian
                    </a>
                </div>
            </div>

            <div class="p-5 divide-y divide-line space-y-3.5">
                @forelse ($currentBudgets->take(4) as $b)
                    @php
                        $pct = $b->calculated_percentage ?? 0;
                        $isOver = $b->calculated_is_over ?? false;
                    @endphp
                    <div class="pt-3 first:pt-0">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5 text-xs mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="font-semibold text-charcoal text-[13px] truncate">{{ $b->category?->name ?? 'Umum' }}</span>
                                @if ($isOver)
                                    <span class="text-[10px] font-bold text-red bg-rose-100 dark:bg-rose-950/60 px-1.5 py-0.5 rounded">Melebihi batas</span>
                                @endif
                            </div>
                            <div class="flex items-center gap-1.5 font-mono text-xs tabular-nums">
                                <span class="privacy-balance font-bold {{ $isOver ? 'text-red' : 'text-charcoal' }}" data-raw-value="{{ 'Rp ' . number_format($b->calculated_spent, 0, ',', '.') }}">
                                    Rp {{ number_format($b->calculated_spent, 0, ',', '.') }}
                                </span>
                                <span class="text-muted">/</span>
                                <span class="text-muted privacy-balance" data-raw-value="{{ 'Rp ' . number_format($b->limit_amount, 0, ',', '.') }}">
                                    Rp {{ number_format($b->limit_amount, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                        <div class="w-full bg-cream rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full {{ $isOver ? 'bg-red' : ($pct > 80 ? 'bg-ochre' : 'bg-forest') }}" style="width: {{ min(100, $pct) }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-muted space-y-2.5">
                        <p class="m-0">Belum ada pos anggaran aktif untuk bulan ini.</p>
                        <div>
                            <a href="{{ route('budgets.index') }}" class="text-forest font-bold hover:underline">
                                + Atur Anggaran Kategori
                            </a>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-credit">
            <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-charcoal m-0">Kewajiban Kredit &amp; Cicilan</h2>

                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this)"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                        title="Sembunyikan / Tampilkan Kewajiban Kredit"
                        aria-label="Sembunyikan atau tampilkan kewajiban kredit"
                    >
                        <span class="privacy-toggle-icon"></span>
                    </button>
                    <a href="{{ route('credit.index') }}" class="text-xs font-semibold text-forest hover:underline">
                        Kelola
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-line border-b border-line bg-surface">
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Limit Gabungan</span>
                    <span class="text-xs sm:text-sm font-bold font-mono text-charcoal block sm:mt-0.5 privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalCreditLimit, $decDashLimit, ',', '.') }}">
                        Rp {{ number_format($totalCreditLimit, $decDashLimit, ',', '.') }}
                    </span>
                </div>
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Kewajiban Terpakai</span>
                    <span class="text-xs sm:text-sm font-bold font-mono text-ochre block sm:mt-0.5 privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalCreditLiability, $decDashLiab, ',', '.') }}">
                        Rp {{ number_format($totalCreditLiability, $decDashLiab, ',', '.') }}
                    </span>
                </div>
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="block text-[10.5px] uppercase font-semibold text-muted">Limit Tersedia</span>
                    <span class="text-xs sm:text-sm font-bold font-mono text-forest block sm:mt-0.5 privacy-balance" data-raw-value="{{ 'Rp ' . number_format($totalAvailableCredit, $decDashAvail, ',', '.') }}">
                        Rp {{ number_format($totalAvailableCredit, $decDashAvail, ',', '.') }}
                    </span>
                </div>
            </div>

            <div class="divide-y divide-line">
                @forelse ($upcomingInstallments as $inst)
                    @php
                        $dueStatus = $inst->dueStatus();
                    @endphp
                    <div class="px-5 py-3 flex flex-wrap items-center justify-between text-xs hover:bg-surface transition gap-2 sm:gap-3">
                        <div class="min-w-0 flex-1">
                            @if ($inst->installmentPlan)
                                <a href="{{ route('credit.plans.show', $inst->installmentPlan) }}" class="font-semibold text-[13px] text-charcoal hover:text-forest block truncate">
                                    {{ $inst->installmentPlan->name }}
                                </a>
                            @else
                                <span class="font-semibold text-[13px] text-charcoal block truncate">Cicilan</span>
                            @endif
                            <div class="text-[11px] text-muted flex items-center flex-wrap gap-x-1.5 gap-y-0.5 mt-0.5">
                                <span class="truncate">{{ $inst->installmentPlan?->creditAccount?->name }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span>Jatuh Tempo: {{ $inst->due_date?->format('d M Y') }}</span>
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="font-mono font-bold text-[13px] block privacy-balance" data-raw-value="{{ 'Rp ' . number_format($inst->total_amount, 0, ',', '.') }}">
                                Rp {{ number_format($inst->total_amount, 0, ',', '.') }}
                            </span>
                            <span class="inline-block mt-0.5 text-[10px] px-1.5 py-0.5 rounded font-semibold {{ $dueStatus === 'overdue' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : ($dueStatus === 'due_today' ? 'bg-ochre-soft text-ochre' : 'bg-cream text-muted') }}">
                                {{ $inst->dueStatusLabel() }}
                            </span>
                        </div>
                    </div>
                @empty
                    <div class="p-7 text-center text-xs text-muted">
                        Tidak ada tagihan cicilan berjalan.
                    </div>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-5 panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-goals">
            <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-charcoal truncate m-0">Target Tabungan &amp; Impian</h2>

                <div class="flex items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this)"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                        title="Sembunyikan / Tampilkan Target Impian"
                        aria-label="Sembunyikan atau tampilkan target impian"
                    >
                        <span class="privacy-toggle-icon"></span>
                    </button>
                    <a href="{{ route('goals.index') }}" class="text-xs font-semibold text-forest hover:underline">
                        Lihat
                    </a>
                </div>
            </div>

            <div class="p-5 divide-y divide-line space-y-3.5">
                @forelse ($activeGoals as $goal)
                    @php
                        $prog = $goal->percentage();
                    @endphp
                    <div class="pt-3 first:pt-0">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5 text-xs mb-1.5">
                            <a href="{{ route('goals.show', $goal) }}" class="font-semibold text-[13px] text-charcoal hover:text-forest truncate">
                                {{ $goal->name }}
                            </a>
                            <div class="flex items-center gap-1.5 font-mono text-xs tabular-nums">
                                <span class="privacy-balance font-bold text-forest" data-raw-value="{{ 'Rp ' . number_format($goal->current_amount, 0, ',', '.') }}">
                                    Rp {{ number_format($goal->current_amount, 0, ',', '.') }}
                                </span>
                                <span class="text-muted">/</span>
                                <span class="text-muted privacy-balance" data-raw-value="{{ 'Rp ' . number_format($goal->target_amount, 0, ',', '.') }}">
                                    Rp {{ number_format($goal->target_amount, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                        <div class="w-full bg-cream rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full bg-forest" style="width: {{ $prog }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-xs text-muted space-y-2.5">
                        <p class="m-0">Belum ada target tabungan aktif.</p>
                        <div>
                            <a href="{{ route('goals.index') }}" class="text-forest font-bold hover:underline">
                                + Buat Target Tabungan Baru
                            </a>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 panel-card p-0 overflow-hidden" data-privacy-scope="dashboard-short-plans">
            <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <h2 class="text-sm font-bold text-charcoal truncate m-0">Short Plan</h2>
                    @if ($shortPlanActiveCount > 0)
                        <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-cream text-muted border border-line">
                            {{ $shortPlanActiveCount }}
                        </span>
                    @endif
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        onclick="toggleCardPrivacy(this)"
                        class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                        title="Sembunyikan / Tampilkan Nominal Short Plan"
                        aria-label="Sembunyikan atau tampilkan nominal short plan"
                    >
                        <span class="privacy-toggle-icon"></span>
                    </button>
                    <a href="{{ route('short-plans.create') }}" class="min-h-[38px] sm:min-h-0 sm:h-7 px-3 sm:px-2.5 text-xs font-semibold rounded-md bg-forest text-white hover:bg-forest-hover transition inline-flex items-center">
                        + Rencana
                    </a>
                    <a href="{{ route('short-plans.index') }}" class="text-xs font-semibold text-forest hover:underline">
                        Kelola
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-line border-b border-line bg-surface">
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="text-[10.5px] uppercase font-semibold text-muted block">Total Estimasi Aktif</span>
                    <span class="text-xs sm:text-sm font-bold font-mono text-charcoal block sm:mt-0.5 privacy-balance" data-raw-value="{{ 'Rp ' . number_format($shortPlanActiveTotal, 0, ',', '.') }}">
                        Rp {{ number_format($shortPlanActiveTotal, 0, ',', '.') }}
                    </span>
                </div>
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="text-[10.5px] uppercase font-semibold text-muted block">Mendesak / Dekat</span>
                    <span class="text-xs sm:text-sm font-bold {{ $shortPlanUrgentCount > 0 ? 'text-red' : 'text-charcoal' }} block sm:mt-0.5">
                        {{ $shortPlanUrgentCount }} Rencana
                    </span>
                </div>
                <div class="p-3.5 flex items-center justify-between sm:block">
                    <span class="text-[10.5px] uppercase font-semibold text-muted block">Kecukupan Saldo Cair</span>
                    @if ($shortPlanCoverage >= 0)
                        <span class="text-xs sm:text-sm font-bold text-forest block sm:mt-0.5">
                            Cukup (+<span class="font-mono privacy-balance" data-raw-value="{{ 'Rp ' . number_format($shortPlanCoverage, 0, ',', '.') }}">Rp {{ number_format($shortPlanCoverage, 0, ',', '.') }}</span>)
                        </span>
                    @else
                        <span class="text-xs sm:text-sm font-bold text-red block sm:mt-0.5">
                            Kurang <span class="font-mono privacy-balance" data-raw-value="{{ 'Rp ' . number_format(abs($shortPlanCoverage), 0, ',', '.') }}">Rp {{ number_format(abs($shortPlanCoverage), 0, ',', '.') }}</span>
                        </span>
                    @endif
                </div>
            </div>

            <div class="divide-y divide-line">
                @forelse ($activeShortPlans as $plan)
                    @php
                        $planItemsCount = $plan->items->count();
                        $planCheckedCount = $plan->items->where('is_checked', true)->count();
                    @endphp
                    <div class="px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-surface transition">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center flex-wrap gap-2">
                                <a href="{{ route('short-plans.show', $plan) }}" class="text-[13px] font-semibold text-charcoal hover:text-forest truncate">
                                    {{ $plan->title }}
                                </a>
                                @include('short-plans.partials._badges', ['plan' => $plan, 'now' => $now])
                            </div>
                            <div class="text-xs text-muted flex items-center flex-wrap gap-x-1.5 gap-y-0.5 mt-0.5">
                                <span>{{ $plan->account?->name ?? 'Rekening belum dipilih' }}</span>
                                @if ($plan->category)
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ $plan->category->name }}</span>
                                @endif
                                @if ($planItemsCount > 0)
                                    <span aria-hidden="true">&middot;</span>
                                    <span class="font-semibold text-forest">{{ $planCheckedCount }}/{{ $planItemsCount }} item</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                            <span class="text-[13px] font-bold font-mono text-charcoal privacy-balance" data-raw-value="{{ 'Rp ' . number_format($plan->planned_amount, 0, ',', '.') }}">
                                Rp {{ number_format($plan->planned_amount, 0, ',', '.') }}
                            </span>
                            <a href="{{ route('short-plans.show', $plan) }}" class="text-xs font-semibold text-forest hover:underline">
                                Detail
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="p-7 text-center text-xs text-muted space-y-2.5">
                        <p class="m-0">Belum ada rencana pengeluaran jangka pendek yang aktif.</p>
                        <div>
                            <a href="{{ route('short-plans.create') }}" class="text-forest font-bold hover:underline">
                                + Buat Short Plan Pertama
                            </a>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="lg:col-span-5 panel-card p-0 overflow-hidden flex flex-col justify-between" data-privacy-scope="dashboard-receivables">
            <div>
                <div class="px-5 py-3.5 border-b border-line flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <h2 class="text-sm font-bold text-charcoal truncate m-0">Piutang &amp; Talangan</h2>
                        @if (($activeReceivablesCount ?? 0) > 0)
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-cream text-muted border border-line">
                                {{ $activeReceivablesCount }}
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            onclick="toggleCardPrivacy(this)"
                            class="privacy-card-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:w-7 lg:h-7 rounded-lg border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer shrink-0"
                            title="Sembunyikan / Tampilkan Nominal Piutang"
                            aria-label="Sembunyikan atau tampilkan nominal piutang"
                        >
                            <span class="privacy-toggle-icon"></span>
                        </button>
                        <a href="{{ route('receivables.create') }}" class="min-h-[38px] sm:min-h-0 sm:h-7 px-3 sm:px-2.5 text-xs font-semibold rounded-md bg-forest text-white hover:bg-forest-hover transition inline-flex items-center">
                            + Piutang
                        </a>
                    </div>
                </div>

                <div class="divide-y divide-line">
                    <div class="px-5 py-4 flex items-baseline justify-between gap-3">
                        <span class="text-xs font-medium text-muted">Total Sisa Piutang</span>
                        <span class="text-base font-bold font-mono text-charcoal privacy-balance" data-raw-value="{{ 'Rp ' . number_format($activeReceivablesTotal ?? 0, 0, ',', '.') }}">
                            Rp {{ number_format($activeReceivablesTotal ?? 0, 0, ',', '.') }}
                        </span>
                    </div>
                    <div class="px-5 py-4 flex items-baseline justify-between gap-3">
                        <span class="text-xs font-medium text-muted">Piutang Aktif</span>
                        <span class="text-sm font-bold text-charcoal tabular-nums">
                            {{ $activeReceivablesCount ?? 0 }} Catatan
                        </span>
                    </div>
                    <div class="px-5 py-4 flex items-baseline justify-between gap-3">
                        <span class="text-xs font-medium text-muted">Lewat Jatuh Tempo</span>
                        <span class="text-sm font-bold tabular-nums {{ ($overdueReceivablesCount ?? 0) > 0 ? 'text-red' : 'text-forest' }}">
                            {{ $overdueReceivablesCount ?? 0 }} Jatuh Tempo
                        </span>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3 bg-surface border-t border-line text-xs flex items-center justify-between">
                <span class="text-muted">Kelola pinjaman &amp; patungan</span>
                <a href="{{ route('receivables.index') }}" class="text-forest font-semibold hover:underline">
                    Buka Piutang
                </a>
            </div>
        </div>
    </section>

    @push('scripts')
    <script>
        let timelineExpanded = false;
        function toggleTimelineExpand() {
            timelineExpanded = !timelineExpanded;
            const currentFlow = window.currentTimelineFlow || 'all';
            document.querySelectorAll('.timeline-event-overflow').forEach(el => {
                if (timelineExpanded) {
                    if (currentFlow === 'all' ||
                        (currentFlow === 'overdue' && el.getAttribute('data-is-overdue') === 'true') ||
                        el.getAttribute('data-flow') === currentFlow) {
                        el.classList.remove('hidden');
                    }
                } else {
                    el.classList.add('hidden');
                }
            });
            const btn = document.getElementById('timelineExpandBtn');
            if (btn) {
                btn.innerHTML = timelineExpanded
                    ? '<span>Sembunyikan Sebagian</span> <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>'
                    : '<span>Tampilkan Selengkapnya</span> <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>';
            }
        }

        window.currentTimelineFlow = 'all';
        function filterTimelineEvents(flow, btn) {
            window.currentTimelineFlow = flow;
            document.querySelectorAll('.timeline-filter-btn').forEach(b => {
                b.classList.remove('bg-forest', 'text-white', 'bg-red');
                b.classList.add('text-muted');
            });
            if (btn) {
                if (flow === 'overdue') {
                    btn.classList.add('bg-red', 'text-white');
                } else {
                    btn.classList.add('bg-forest', 'text-white');
                }
                btn.classList.remove('text-muted');
            }

            const allRows = document.querySelectorAll('.timeline-event-row');
            let matchCount = 0;
            allRows.forEach((row) => {
                let matches = false;
                if (flow === 'all') {
                    matches = true;
                } else if (flow === 'overdue') {
                    matches = row.getAttribute('data-is-overdue') === 'true';
                } else {
                    matches = row.getAttribute('data-flow') === flow;
                }

                const isOverflow = row.classList.contains('timeline-event-overflow');
                if (matches) {
                    matchCount++;
                    if (!isOverflow || timelineExpanded || flow === 'overdue') {
                        row.classList.remove('hidden');
                    } else {
                        row.classList.add('hidden');
                    }
                } else {
                    row.classList.add('hidden');
                }
            });

            const emptyNotice = document.getElementById('timelineEmptyFilter');
            if (emptyNotice) {
                if (matchCount === 0 && allRows.length > 0) {
                    emptyNotice.classList.remove('hidden');
                } else {
                    emptyNotice.classList.add('hidden');
                }
            }
        }
    </script>
    @endpush
</x-layouts.app>
