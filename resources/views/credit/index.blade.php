<x-layouts.app title="Kredit & Cicilan">
    <div class="flex flex-col xl:flex-row xl:items-end xl:justify-between gap-4 xl:gap-6 mb-6">
        <div class="min-w-0 flex-1 xl:max-w-lg">
            <h1 class="font-serif text-3xl sm:text-4xl text-charcoal font-normal tracking-tight mb-1">
                Kredit &amp; Cicilan
            </h1>
            <p class="text-xs text-muted leading-relaxed">
                Kelola belanja, cicilan, dan tagihan <strong>Kartu Kredit / PayLater</strong> terpisah dari saldo kas. Untuk tagihan rutin, gunakan <a href="{{ route('recurring.index') }}" class="text-forest font-semibold hover:underline">Jadwal Berulang</a>.
            </p>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap xl:flex-nowrap items-center gap-2 w-full sm:w-auto xl:justify-end xl:shrink-0">
            <button
                type="button"
                onclick="toggleCardPrivacy(this, '[data-privacy-scope=\'credit-metrics\']')"
                class="privacy-card-toggle btn-arus-secondary col-span-1 sm:w-auto whitespace-nowrap shadow-xs cursor-pointer"
                title="Sembunyikan / Tampilkan Nominal Ringkasan Kredit"
            >
                <span class="privacy-toggle-icon text-muted"></span>
                <span class="privacy-toggle-text">Nominal Ringkasan</span>
            </button>
            <button
                type="button"
                onclick="openCreditFacilityModal()"
                class="btn-arus-secondary col-span-1 sm:w-auto whitespace-nowrap shadow-xs cursor-pointer"
                title="Kelola Fasilitas Limit Gabungan (Shared Limit)"
            >
                <svg class="w-3.5 h-3.5 text-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                </svg>
                <span>Limit Gabungan</span>
            </button>
            <button
                type="button"
                onclick="openCreditAccountModal()"
                class="btn-arus-secondary col-span-2 sm:w-auto whitespace-nowrap shadow-xs cursor-pointer"
            >
                <svg class="w-3.5 h-3.5 text-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Akun Kredit</span>
            </button>
            <a
                href="{{ route('credit.purchases.create') }}"
                class="btn-arus-primary col-span-2 sm:w-auto whitespace-nowrap shadow-xs cursor-pointer"
            >
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Catat Belanja Cicilan</span>
            </a>
        </div>
    </div>

    <!-- Alert Status Feedback -->
    @if (session('status'))
        <div class="mb-6 p-4 rounded-xl border border-emerald-500/20 bg-emerald-50/60 dark:bg-emerald-950/20 text-emerald-800 dark:text-emerald-300 text-xs flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>✓</span>
                <span>{{ session('status') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-800 font-bold ml-4">✕</button>
        </div>
    @endif

    <!-- Error Validation Feedback -->
    @if ($errors->any())
        <div class="mb-6 p-4 rounded-xl border border-red/20 bg-red/10 text-red text-xs">
            <div class="font-bold mb-1">Terjadi kesalahan pada data:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Alert: Cicilan Terlambat / Jatuh Tempo Segera -->
    @if ($overdueInstallments->isNotEmpty())
        @php
            $overdueBaseTotal = (float) $overdueInstallments->sum('total_amount');
            $overdueLateTotal = round((float) $overdueInstallments->sum(fn ($i) => $i->estimatedLateInterest()), 2);
        @endphp
        <div class="mb-6 p-4 rounded-xl border border-red/30 bg-red/10 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start sm:items-center gap-3">
                <span class="w-8 h-8 rounded-lg bg-red text-white flex items-center justify-center shrink-0" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </span>
                <div>
                    <span class="font-bold text-red text-sm block">Perhatian: Ada {{ $overdueInstallments->count() }} cicilan terlambat melewati tanggal jatuh tempo!</span>
                    <span class="text-muted">
                        Total tunggakan: <strong class="text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($overdueBaseTotal, 0, ',', '.') }}">Rp {{ number_format($overdueBaseTotal, 0, ',', '.') }}</strong>@if ($overdueLateTotal > 0) + estimasi bunga terlambat <strong class="text-red privacy-balance" data-raw-value="Rp {{ number_format($overdueLateTotal, fmod($overdueLateTotal, 1.0) == 0.0 ? 0 : 2, ',', '.') }}">Rp {{ number_format($overdueLateTotal, fmod($overdueLateTotal, 1.0) == 0.0 ? 0 : 2, ',', '.') }}</strong>@endif. Segera lakukan pelunasan untuk menjaga kesehatan finansial Anda.
                    </span>
                </div>
            </div>
            <a href="{{ route('credit.index', ['tab' => 'plans']) }}" class="self-start sm:self-auto min-h-[36px] inline-flex items-center px-3.5 py-1.5 bg-red text-white font-bold rounded-lg hover:bg-red/90 transition shadow-xs text-xs whitespace-nowrap">
                Lihat Tagihan &rarr;
            </a>
        </div>
    @elseif ($dueSoonInstallments->isNotEmpty())
        <div class="mb-6 p-4 rounded-xl border border-ochre/30 bg-ochre-soft text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start sm:items-center gap-3">
                <span class="w-8 h-8 rounded-lg bg-ochre text-white flex items-center justify-center shrink-0" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </span>
                <div>
                    <span class="font-bold text-amber-800 dark:text-amber-300 text-sm block">Pengingat: Ada {{ $dueSoonInstallments->count() }} cicilan jatuh tempo dalam 3 hari ke depan.</span>
                    <span class="text-muted">Total tagihan terdekat: <strong class="text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($dueSoonInstallments->sum('total_amount'), 0, ',', '.') }}">Rp {{ number_format($dueSoonInstallments->sum('total_amount'), 0, ',', '.') }}</strong>. Pastikan saldo rekening kas mencukupi.</span>
                </div>
            </div>
            <a href="{{ route('credit.index', ['tab' => 'plans']) }}" class="self-start sm:self-auto min-h-[36px] inline-flex items-center px-3.5 py-1.5 bg-amber-600 text-white font-bold rounded-lg hover:bg-amber-700 transition shadow-xs text-xs whitespace-nowrap">
                Periksa Jadwal &rarr;
            </a>
        </div>
    @endif

    <!-- Metric Overview Cards -->
    <div data-privacy-scope="credit-metrics" class="privacy-scope grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <!-- Total Limit Kredit -->
        <div class="panel-card p-5 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between text-muted text-xs mb-2">
                    <span class="font-semibold uppercase tracking-wider text-[11px]">Total Limit Kredit</span>
                    <svg class="w-4 h-4 text-muted shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" />
                    </svg>
                </div>
                <div class="font-serif text-2xl font-medium text-charcoal">
                    @php $decLim = fmod((float) $totalCreditLimit, 1.0) == 0.0 ? 0 : 2; @endphp
                    <span class="privacy-balance" data-raw-value="Rp {{ number_format($totalCreditLimit, $decLim, ',', '.') }}">Rp {{ number_format($totalCreditLimit, $decLim, ',', '.') }}</span>
                </div>
            </div>
            <div class="mt-2.5 text-xs text-muted">
                Dari {{ $revolvingAccountsCount }} akun berlimit aktif
            </div>
        </div>

        <!-- Total Kewajiban Aktif -->
        <div class="panel-card p-5 border-amber-500/35 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between text-muted text-xs mb-2">
                    <span class="font-semibold uppercase tracking-wider text-[11px]">Total Kewajiban</span>
                    <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div class="font-serif text-2xl font-medium text-amber-600 dark:text-amber-400">
                    @php $decLiab = fmod((float) $totalLiability, 1.0) == 0.0 ? 0 : 2; @endphp
                    <span class="privacy-balance" data-raw-value="Rp {{ number_format($totalLiability, $decLiab, ',', '.') }}">Rp {{ number_format($totalLiability, $decLiab, ',', '.') }}</span>
                </div>
            </div>
            <div class="mt-2.5 text-xs text-muted">
                {{ $activePlans->count() }} rencana cicilan berjalan
                @if ($loanLiability > 0)
                    @php $decLoanLiab = fmod((float) $loanLiability, 1.0) == 0.0 ? 0 : 2; @endphp
                    <span class="block text-[11px] text-muted mt-0.5">(Termasuk pinjaman Rp {{ number_format($loanLiability, $decLoanLiab, ',', '.') }})</span>
                @endif
            </div>
        </div>

        <!-- Sisa Limit Tersedia -->
        <div class="panel-card p-5 border-forest/35 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between text-muted text-xs mb-2">
                    <span class="font-semibold uppercase tracking-wider text-[11px]">Limit Tersedia</span>
                    <svg class="w-4 h-4 text-forest shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div class="font-serif text-2xl font-medium text-forest">
                    @php $decAvail = fmod((float) $totalAvailableLimit, 1.0) == 0.0 ? 0 : 2; @endphp
                    <span class="privacy-balance" data-raw-value="Rp {{ number_format($totalAvailableLimit, $decAvail, ',', '.') }}">Rp {{ number_format($totalAvailableLimit, $decAvail, ',', '.') }}</span>
                </div>
            </div>
            <div class="mt-2.5 text-xs text-muted">
                Dapat digunakan belanja
            </div>
        </div>

        <!-- Rasio Utilisasi Kredit -->
        <div class="panel-card p-5 flex flex-col justify-between {{ $utilizationStatus === 'safe' ? 'border-emerald-500/35' : ($utilizationStatus === 'moderate' ? 'border-amber-500/35' : 'border-red/35') }}">
            <div>
                <div class="flex items-center justify-between text-muted text-xs mb-2">
                    <span class="font-semibold uppercase tracking-wider text-[11px]">Utilisasi Limit</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded {{ $utilizationStatus === 'safe' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : ($utilizationStatus === 'moderate' ? 'bg-amber-500/10 text-amber-600' : 'bg-red/10 text-red') }}">
                        {{ $utilizationStatus === 'safe' ? 'Aman (<30%)' : ($utilizationStatus === 'moderate' ? 'Waspada' : 'Tinggi') }}
                    </span>
                </div>
                <div class="font-serif text-2xl font-medium text-charcoal">
                    {{ $totalUtilizationRate }}%
                </div>
            </div>
            <div class="w-full bg-cream rounded-full h-1.5 mt-3 overflow-hidden border border-line/40">
                <div class="h-full rounded-full transition-all duration-300 {{ $utilizationStatus === 'safe' ? 'bg-forest' : ($utilizationStatus === 'moderate' ? 'bg-amber-500' : 'bg-red') }}" style="width: {{ min(100, $totalUtilizationRate) }}%"></div>
            </div>
        </div>
    </div>

    <!-- Proyeksi Beban Cicilan 6 Bulan Mendatang -->
    @if ($totalLiability > 0)
        <div class="panel-card p-5 mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                <div>
                    <h3 class="font-serif text-base text-charcoal font-medium">Proyeksi Beban Cicilan (6 Bulan Mendatang)</h3>
                    <p class="text-xs text-muted">Estimasi komitmen kas bulanan berdasarkan jadwal jatuh tempo cicilan aktif saat ini.</p>
                </div>
                <span class="text-xs font-mono font-bold text-forest bg-forest-light px-2.5 py-1 rounded-full border border-forest/20">
                    Sisa Pokok: <span class="privacy-balance" data-raw-value="Rp {{ number_format($totalLiability, 0, ',', '.') }}">Rp {{ number_format($totalLiability, 0, ',', '.') }}</span>
                </span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                @foreach ($monthlyProjections as $proj)
                    <div class="p-3 rounded-xl border border-line bg-cream/30 dark:bg-sidebar/40 flex flex-col justify-between">
                        <span class="text-[11px] font-bold text-muted uppercase">{{ $proj['month_short'] }}</span>
                        <div class="mt-2">
                            <span class="font-mono text-sm font-bold {{ $proj['total_amount'] > 0 ? 'text-charcoal' : 'text-muted' }} privacy-balance" data-raw-value="Rp {{ number_format($proj['total_amount'], 0, ',', '.') }}">
                                Rp {{ number_format($proj['total_amount'], 0, ',', '.') }}
                            </span>
                            @if ($proj['total_amount'] > 0)
                                <div class="w-full bg-cream rounded-full h-1.5 mt-2 overflow-hidden border border-line/40">
                                    <div class="h-full bg-forest rounded-full" style="width: {{ $totalLiability > 0 ? min(100, round(($proj['total_amount'] / $totalLiability) * 100)) : 0 }}%"></div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Navigation Tabs -->
    <div class="flex items-center gap-2 border-b border-line mb-6 overflow-x-auto whitespace-nowrap">
        <a 
            href="{{ route('credit.index', ['tab' => 'accounts']) }}" 
            class="min-h-[44px] px-4 py-3 text-xs font-bold border-b-2 transition inline-flex items-center shrink-0 {{ $tab === 'accounts' ? 'border-forest text-forest' : 'border-transparent text-muted hover:text-charcoal' }}"
        >
            Akun Kredit & Kartu ({{ $creditAccounts->count() }})
        </a>
        <a 
            href="{{ route('credit.index', ['tab' => 'plans']) }}" 
            class="min-h-[44px] px-4 py-3 text-xs font-bold border-b-2 transition inline-flex items-center shrink-0 {{ $tab === 'plans' ? 'border-forest text-forest' : 'border-transparent text-muted hover:text-charcoal' }}"
        >
            Cicilan Berjalan ({{ $activePlans->count() }})
        </a>
        <a 
            href="{{ route('credit.index', ['tab' => 'history']) }}" 
            class="min-h-[44px] px-4 py-3 text-xs font-bold border-b-2 transition inline-flex items-center shrink-0 {{ $tab === 'history' ? 'border-forest text-forest' : 'border-transparent text-muted hover:text-charcoal' }}"
        >
            Riwayat Selesai ({{ $completedPlans->count() }})
        </a>
        <a 
            href="{{ route('credit.payoff.index') }}" 
            class="min-h-[44px] px-4 py-3 text-xs font-bold border-b-2 transition inline-flex items-center shrink-0 border-transparent text-forest dark:text-emerald-400 hover:text-forest-hover"
        >
            <span class="mr-1">🎯</span> Rencana Pelunasan Utang
        </a>
    </div>

    <!-- Tab 1: Akun Kredit & Kartu -->
    @if ($tab === 'accounts')
        @if ($creditAccounts->isEmpty())
            <div class="panel-card p-12 text-center">
                <div class="text-4xl mb-3">💳</div>
                <h3 class="font-serif text-lg text-charcoal font-medium mb-1">Belum Ada Akun Kredit atau Kartu</h3>
                <p class="text-xs text-muted max-w-md mx-auto mb-5">
                    Tambahkan kartu kredit, layanan paylater, atau pinjaman untuk memantau limit dan memecah belanja menjadi cicilan rapi.
                </p>
                <button 
                    type="button" 
                    onclick="openCreditAccountModal()" 
                    class="min-h-[44px] inline-flex items-center gap-1.5 px-4 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer shadow-xs"
                >
                    + Tambah Akun Kredit Pertama
                </button>
            </div>
        @else
            @if ($creditFacilities->isNotEmpty())
                <!-- Ringkasan Limit Gabungan (Kartu Utama & Pendamping) -->
                <div class="mb-6 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-charcoal uppercase tracking-wider">Limit Gabungan (Kartu Utama & Pendamping)</span>
                            <span class="text-[10px] bg-forest/10 text-forest font-bold px-2 py-0.5 rounded-full">{{ $creditFacilities->count() }} Grup Limit</span>
                        </div>
                        <button type="button" onclick="openCreditFacilityModal()" class="text-xs font-bold text-forest hover:text-forest-hover cursor-pointer inline-flex items-center gap-1">
                            <span>+ Buat Grup Limit</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach ($creditFacilities as $fac)
                            @php
                                            $facLiability = $fac->currentLiability();
                                            $facLimit = $fac->effectiveLimit();
                                            $facAvailable = $fac->availableLimit();
                                            $facPercent = $facLimit > 0 ? min(100, round(($facLiability / $facLimit) * 100)) : 0;
                            @endphp
                            <div class="panel-card p-4.5 border border-line bg-panel hover:shadow-xs transition flex flex-col justify-between">
                                <div>
                                    <div class="flex items-start justify-between gap-2 mb-2">
                                        <div>
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-sm">🔗</span>
                                                <h4 class="font-bold text-sm text-charcoal">{{ $fac->name }}</h4>
                                            </div>
                                            <span class="text-[11px] text-muted">Fasilitas Plafon Bersama</span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-[11px] px-2 py-0.5 rounded font-bold {{ $facPercent > 80 ? 'bg-red/10 text-red' : 'bg-forest/10 text-forest' }}">
                                                {{ $facPercent }}% Terpakai
                                            </span>
                                            <button
                                                type="button"
                                                onclick="openLimitManagerModal({ kind: 'facility', id: {{ $fac->id }}, name: '{{ addslashes($fac->name) }}', isSharedNoSub: false, permanentLimit: {{ $fac->permanentLimit() }}, temporaryLimit: {{ (float) ($fac->temporary_limit ?? 0) }}, hasActiveTemp: {{ $fac->hasActiveTemporaryLimit() ? 'true' : 'false' }}, startsAt: '{{ $fac->temporary_limit_starts_at?->toDateString() ?? '' }}', expiresAt: '{{ $fac->temporary_limit_expires_at?->toDateString() ?? '' }}', tempNotes: '{{ addslashes($fac->temporary_limit_notes ?? '') }}', currentLiability: {{ $facLiability }} })"
                                                class="px-2 py-0.5 rounded border border-forest/30 bg-forest/10 text-forest hover:bg-forest hover:text-white transition inline-flex items-center justify-center cursor-pointer text-[11px] font-bold"
                                                title="Kelola New Limit & Extra Limit Fasilitas"
                                            >
                                                Kelola Limit
                                            </button>
                                            <button 
                                                type="button" 
                                                onclick="openEditCreditFacilityModal({{ json_encode($fac) }})" 
                                                class="w-6 h-6 rounded border border-line bg-panel text-muted hover:text-charcoal transition inline-flex items-center justify-center cursor-pointer text-xs" 
                                                title="Edit Fasilitas"
                                            >
                                                ✏️
                                            </button>
                                            <form method="POST" action="{{ route('credit.facilities.destroy', $fac) }}" data-confirm-title="Hapus Fasilitas Kredit" data-confirm-message="Hapus fasilitas limit bersama ini? Kartu anggotanya akan tetap ada dan dikembalikan ke limit mandiri." data-confirm-ok="Ya, Hapus" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="w-6 h-6 rounded border border-line bg-panel text-muted hover:text-red transition inline-flex items-center justify-center cursor-pointer text-xs" title="Hapus Fasilitas">
                                                    🗑️
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <!-- Progress Bar Limit Gabungan -->
                                    <div class="w-full bg-cream rounded-full h-2 mb-3 overflow-hidden border border-line/40">
                                        <div class="h-full rounded-full transition-all duration-300 {{ $facPercent > 80 ? 'bg-red' : 'bg-forest' }}" style="width: {{ $facPercent }}%"></div>
                                    </div>

                                    <div class="grid grid-cols-3 gap-2 text-xs border-t border-line/50 pt-2.5 mb-2">
                                        <div>
                                            <span class="text-[10px] text-muted block">Total Plafon:</span>
                                            <span class="font-bold text-charcoal privacy-balance" data-raw-value="{{ $fac->formatted_effective_limit }}">{{ $fac->formatted_effective_limit }}</span>
                                        </div>
                                        <div>
                                            <span class="text-[10px] text-muted block">Total Terpakai:</span>
                                            <span class="font-semibold text-amber-600 dark:text-amber-400 privacy-balance" data-raw-value="{{ $fac->formatted_liability }}">{{ $fac->formatted_liability }}</span>
                                        </div>
                                        <div>
                                            <span class="text-[10px] text-muted block">Sisa Pool:</span>
                                            <span class="font-bold text-forest privacy-balance" data-raw-value="{{ $fac->formatted_available_limit }}">{{ $fac->formatted_available_limit }}</span>
                                        </div>
                                    </div>
                                    @if ($fac->hasActiveTemporaryLimit())
                                        <div class="mb-2.5 text-[11px] flex flex-wrap items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-300">
                                            <span>
                                                Permanen {{ $fac->formatted_total_limit }} + Extra Limit <strong class="font-mono">+{{ $fac->formatted_temporary_limit }}</strong>
                                                @if ($fac->temporary_limit_expires_at)
                                                    (s.d. {{ $fac->temporary_limit_expires_at->format('d M Y') }})
                                                @endif
                                            </span>
                                            <form method="POST" action="{{ route('credit.facilities.extraLimit.destroy', $fac) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-[10px] font-bold underline hover:text-red cursor-pointer">Hapus Extra</button>
                                            </form>
                                        </div>
                                    @elseif ($fac->isTemporaryLimitScheduled())
                                        <div class="mb-2.5 text-[11px] px-2.5 py-1.5 rounded-lg bg-sky-500/10 border border-sky-500/20 text-sky-700 dark:text-sky-300">
                                            Extra Limit terjadwal +Rp {{ number_format($fac->temporary_limit, fmod($fac->temporary_limit, 1.0) == 0.0 ? 0 : 2, ',', '.') }} mulai {{ $fac->temporary_limit_starts_at?->format('d M Y') }}
                                        </div>
                                    @elseif ($fac->isTemporaryLimitExpired())
                                        <div class="mb-2.5 text-[10px] text-muted">
                                            • Extra limit fasilitas berakhir {{ $fac->temporary_limit_expires_at?->format('d M Y') }}
                                        </div>
                                    @endif

                                    <!-- Kartu Anggota -->
                                    <div class="border-t border-dashed border-line/60 pt-2">
                                        <span class="text-[10px] text-muted block mb-1">Kartu Anggota ({{ $fac->creditAccounts->count() }}):</span>
                                        @if ($fac->creditAccounts->isEmpty())
                                            <span class="text-[11px] text-muted italic">Belum ada kartu terhubung ke fasilitas ini.</span>
                                        @else
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($fac->creditAccounts as $memberCard)
                                                    <span class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-md bg-cream/70 text-charcoal border border-line/60">
                                                        <span>💳 {{ $memberCard->name }}</span>
                                                        @if ($memberCard->sub_limit)
                                                            <span class="text-[10px] text-muted font-mono">(sub: {{ $memberCard->formatted_sub_limit }})</span>
                                                        @endif
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($creditAccounts as $account)
                    @php
                        $isLoanAccount = $account->isLoan();
                        $usesCreditLimit = $account->usesCreditLimit();
                        $isNonLimitLoan = $account->isNonLimitLoan();
                        $liability = $account->currentLiability();
                        $limit = $account->effectiveLimit();
                        $available = $account->availableLimit();
                        $usagePercent = $limit > 0 ? min(100, round(($liability / $limit) * 100)) : 0;
                        $loanSummary = $isNonLimitLoan ? $account->loanProgressSummary() : null;
                    @endphp
                    <div class="panel-card p-5 flex flex-col justify-between {{ $account->isArchived() ? 'opacity-60 bg-cream/40' : '' }}">
                        <div>
                            <div class="flex items-start justify-between gap-2 mb-3">
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <h3 class="font-semibold text-sm text-charcoal">{{ $account->name }}</h3>
                                        @if ($account->isArchived())
                                            <span class="text-[10px] bg-muted/20 text-muted px-1.5 py-0.5 rounded font-bold uppercase">Diarsipkan</span>
                                        @endif
                                    </div>
                                    <span class="text-[11px] text-muted capitalize">
                                        @if ($isLoanAccount)
                                            {{ $usesCreditLimit ? 'Pinjaman (Dengan Limit)' : 'Pinjaman (Non-Limit)' }}
                                        @else
                                            {{ str_replace('_', ' ', $account->type) }}
                                        @endif
                                    </span>
                                    @if ($account->isSharedFacility())
                                        <div class="mt-1">
                                            <span class="inline-flex items-center gap-1 text-[10px] bg-forest/10 text-forest px-1.5 py-0.5 rounded font-bold">
                                                🔗 Limit Gabungan: {{ $account->creditFacility?->name }}
                                            </span>
                                            @if ($account->sub_limit)
                                                <span class="text-[10px] text-muted block mt-0.5">Sub-limit: {{ $account->formatted_sub_limit }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0">
                                    @if ($isNonLimitLoan && $loanSummary)
                                        <span class="text-xs px-2 py-0.5 rounded font-bold bg-forest/10 text-forest">
                                            {{ $loanSummary['progress_percentage'] }}% Lunas
                                        </span>
                                    @else
                                        <span class="text-xs px-2 py-0.5 rounded font-bold {{ $usagePercent > 80 ? 'bg-red/10 text-red' : 'bg-forest/10 text-forest' }}">
                                            {{ $usagePercent }}% Terpakai
                                        </span>
                                    @endif
                                    <button 
                                        type="button" 
                                        onclick="toggleCardPrivacy(this)" 
                                        class="privacy-card-toggle w-6 h-6 rounded border border-line bg-panel text-muted hover:text-forest transition inline-flex items-center justify-center cursor-pointer text-xs" 
                                        title="Sembunyikan / Tampilkan Nominal Kartu Ini"
                                    >
                                        <span class="privacy-toggle-icon"></span>
                                    </button>
                                </div>
                            </div>

                            <!-- Progress Bar Limit / Pelunasan -->
                            <div class="w-full bg-cream rounded-full h-2 mb-4 overflow-hidden border border-line/40">
                                @if ($isNonLimitLoan && $loanSummary)
                                    <div class="h-full rounded-full transition-all duration-300 bg-forest" style="width: {{ min(100, $loanSummary['progress_percentage']) }}%"></div>
                                @else
                                    <div class="h-full rounded-full transition-all duration-300 {{ $usagePercent > 80 ? 'bg-red' : 'bg-forest' }}" style="width: {{ $usagePercent }}%"></div>
                                @endif
                            </div>

                            <!-- Detail Angka -->
                            <div class="space-y-2 text-xs border-t border-line/60 pt-3">
                                @if ($isNonLimitLoan && $loanSummary)
                                    @php
                                        $decBorrowed = fmod($loanSummary['total_borrowed'], 1.0) == 0.0 ? 0 : 2;
                                        $decPaid = fmod($loanSummary['paid_principal'], 1.0) == 0.0 ? 0 : 2;
                                    @endphp
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">Total Pokok Pinjaman:</span>
                                        <span class="font-semibold text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($loanSummary['total_borrowed'], $decBorrowed, ',', '.') }}">Rp {{ number_format($loanSummary['total_borrowed'], $decBorrowed, ',', '.') }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">Pokok Sudah Dibayar:</span>
                                        <span class="font-semibold text-forest privacy-balance" data-raw-value="Rp {{ number_format($loanSummary['paid_principal'], $decPaid, ',', '.') }}">Rp {{ number_format($loanSummary['paid_principal'], $decPaid, ',', '.') }}</span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">Sisa Kewajiban:</span>
                                        <span class="font-bold text-amber-600 dark:text-amber-400 privacy-balance" data-raw-value="{{ $account->formatted_liability }}">{{ $account->formatted_liability }}</span>
                                    </div>
                                @else
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">{{ $account->isSharedFacility() ? ($account->sub_limit ? 'Sub-limit Kartu:' : 'Plafon Bersama:') : 'Batas Limit:' }}</span>
                                        <span class="font-semibold text-charcoal privacy-balance" data-raw-value="{{ $account->formatted_limit }}">{{ $account->formatted_limit }}</span>
                                    </div>
                                    @if ($account->hasActiveTemporaryLimit())
                                        <div class="flex justify-between items-center text-[11px] text-muted -mt-1 pl-2">
                                            <span>• Limit Permanen:</span>
                                            <span class="privacy-balance" data-raw-value="{{ $account->formatted_permanent_limit }}">{{ $account->formatted_permanent_limit }}</span>
                                        </div>
                                        <div class="flex justify-between items-center text-[11px] text-emerald-700 dark:text-emerald-400 -mt-1 pl-2">
                                            <span>• Temp. Limit{{ $account->temporary_limit_expires_at ? ' (s.d. '.$account->temporary_limit_expires_at->format('d M Y').')' : '' }}:</span>
                                            <span class="font-semibold privacy-balance" data-raw-value="+{{ $account->formatted_temporary_limit }}">+{{ $account->formatted_temporary_limit }}</span>
                                        </div>
                                        @if ($account->temporary_limit_notes)
                                            <div class="text-[10px] text-muted -mt-1 pl-2 italic truncate" title="{{ $account->temporary_limit_notes }}">
                                                • Catatan: {{ $account->temporary_limit_notes }}
                                            </div>
                                        @endif
                                    @elseif ($account->isTemporaryLimitScheduled())
                                        <div class="flex justify-between items-center text-[11px] text-sky-700 dark:text-sky-300 -mt-1 pl-2">
                                            <span>• Extra Limit Terjadwal ({{ $account->temporary_limit_starts_at?->format('d M Y') }}):</span>
                                            <span class="font-semibold">+Rp {{ number_format($account->temporary_limit, fmod($account->temporary_limit, 1.0) == 0.0 ? 0 : 2, ',', '.') }}</span>
                                        </div>
                                    @elseif ($account->isTemporaryLimitExpired())
                                        <div class="flex justify-between items-center text-[10px] text-muted -mt-1 pl-2">
                                            <span>• Temp. limit berakhir {{ $account->temporary_limit_expires_at?->format('d M Y') }}</span>
                                        </div>
                                    @endif
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">Limit Terpakai:</span>
                                        <span class="font-semibold text-amber-600 dark:text-amber-400 privacy-balance" data-raw-value="{{ $account->formatted_liability }}">{{ $account->formatted_liability }}</span>
                                    </div>
                                    @if ($account->nonInstallmentLiability() > 0)
                                        <div class="flex justify-between items-center text-[11px] text-muted -mt-1 pl-2">
                                            <span>• Pokok Cicilan:</span>
                                            <span class="privacy-balance" data-raw-value="Rp {{ number_format($account->installmentPrincipalLiability(), fmod($account->installmentPrincipalLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}">Rp {{ number_format($account->installmentPrincipalLiability(), fmod($account->installmentPrincipalLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}</span>
                                        </div>
                                        <div class="flex justify-between items-center text-[11px] text-muted -mt-1 pl-2">
                                            <span>• Transaksi Non-Cicilan / Biaya:</span>
                                            <span class="privacy-balance" data-raw-value="Rp {{ number_format($account->nonInstallmentLiability(), fmod($account->nonInstallmentLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}">Rp {{ number_format($account->nonInstallmentLiability(), fmod($account->nonInstallmentLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    <div class="flex justify-between items-center">
                                        <span class="text-muted">Limit Tersedia:</span>
                                        <span class="font-bold text-forest privacy-balance" data-raw-value="{{ $account->formatted_available_limit }}">{{ $account->formatted_available_limit }}</span>
                                    </div>
                                @endif
                                @if ($account->installmentInterestAndFeeLiability() > 0)
                                    <div class="flex justify-between items-center text-[11px] text-muted border-t border-dashed border-line/40 pt-1.5 mt-1">
                                        <span title="Total sisa cicilan termasuk bunga sampai lunas (tidak memotong limit kartu)">Sisa Cicilan (+ Bunga):</span>
                                        <span class="font-medium text-charcoal privacy-balance" data-raw-value="Rp {{ number_format($account->installmentTotalLiability(), fmod($account->installmentTotalLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}">Rp {{ number_format($account->installmentTotalLiability(), fmod($account->installmentTotalLiability(), 1.0) == 0.0 ? 0 : 2, ',', '.') }}</span>
                                    </div>
                                @endif
                                @if ($account->billing_cycle_day || $account->due_day)
                                    <div class="flex justify-between items-center text-[11px] text-muted border-t border-dashed border-line/50 pt-2 mt-2">
                                        <span>Cetak: Tgl {{ $account->billing_cycle_day ?? '-' }}</span>
                                        <span>Jatuh Tempo: Tgl {{ $account->due_day ?? '-' }}</span>
                                    </div>
                                @else
                                    <div class="flex justify-between items-center text-[11px] border-t border-dashed border-line/50 pt-2 mt-2">
                                        <span class="text-amber-800 dark:text-amber-300 font-medium">Belum set tgl cetak &amp; tempo</span>
                                        <button type="button" onclick="openEditCreditAccountModal({{ json_encode($account) }})" class="text-[11px] text-forest font-bold hover:underline cursor-pointer min-h-[32px] px-1">
                                            Atur
                                        </button>
                                    </div>
                                @endif
                                @if ($account->lateInterestRuleLabel())
                                    <div class="flex justify-between items-center text-[11px] text-amber-700 dark:text-amber-300 pt-1">
                                        <span class="font-medium">{{ $account->lateInterestRuleLabel() }}</span>
                                    </div>
                                @endif
                            </div>

                            @php
                                $statement = $account->getStatementBill();
                                $paymentSchedules = $account->recurringSchedules->where('type', 'credit_payment')->values();
                                $primaryPaymentSchedule = $paymentSchedules->first();
                                $expenseSchedules = $account->recurringSchedules->where('type', 'expense')->values();
                            @endphp
                            <!-- Box Lembar Tagihan Bulan Ini -->
                            <div class="mt-3 p-3 rounded-xl border border-line bg-cream/40 flex flex-wrap items-center justify-between gap-2.5">
                                <div class="min-w-0">
                                    <span class="text-[10px] text-muted uppercase font-bold tracking-wider block">Tagihan Bulan Ini</span>
                                    <span class="font-serif font-bold text-sm text-charcoal block privacy-balance" data-raw-value="{{ $statement['formatted_total_pending'] }}">
                                        {{ $statement['formatted_total_pending'] }}
                                    </span>
                                    <span class="text-[10px] text-muted block">
                                        {{ $statement['pending_count'] }} item belum lunas
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if (! $account->isArchived() && $statement['pending_count'] > 0)
                                        <x-direct-reminder-button
                                            source-type="credit_statement"
                                            :source-id="$account->id"
                                            :statement-month="$statement['month_year']"
                                            source-label="Tagihan Kredit"
                                            :source-subtitle="$account->name . ' - ' . $statement['month_name']"
                                            :title="'Tagihan ' . $account->name . ' (' . $statement['month_name'] . ')'"
                                            :amount="$statement['total_pending_with_late_interest'] ?: $statement['total_pending']"
                                            :due-date="$statement['due_date']?->toDateString()"
                                            :due-date-label="$statement['due_date']?->translatedFormat('d M Y') ?? '-'"
                                            frequency="monthly"
                                            :notes="'Pengingat lembar tagihan ' . $account->name . ' periode ' . $statement['month_name'] . ' (' . $statement['pending_count'] . ' item menunggu pembayaran).'"
                                            :linked-reminder="($linkedAccountReminders ?? collect())->get($account->id)"
                                            variant="compact"
                                        />
                                    @endif
                                    <a 
                                        href="{{ route('credit.accounts.statement', $account) }}" 
                                        class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 border border-line bg-panel text-charcoal hover:bg-cream rounded-lg text-xs font-bold inline-flex items-center gap-1 shadow-xs transition"
                                        title="Buka Lembar Tagihan (Statement) Bulan Ini"
                                    >
                                        <span>📄 Tagihan</span>
                                    </a>
                                </div>
                            </div>

                            @if ($primaryPaymentSchedule)
                                <div class="mt-3 p-3 rounded-xl border border-line bg-panel space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] text-muted uppercase font-bold tracking-wider">
                                            Jadwal Bayar Rutin{{ $paymentSchedules->count() > 1 ? ' (' . $paymentSchedules->count() . ')' : '' }}
                                        </span>
                                        @include('credit.partials._recurring-status-badge', ['schedule' => $primaryPaymentSchedule, 'tz' => $tz])
                                    </div>
                                    <div class="flex items-baseline justify-between gap-2">
                                        <a
                                            href="{{ route('recurring.show', $primaryPaymentSchedule) }}"
                                            class="text-xs font-bold text-charcoal hover:text-forest hover:underline truncate"
                                        >
                                            {{ $primaryPaymentSchedule->name }}
                                        </a>
                                        <span class="text-[11px] font-mono font-semibold text-charcoal shrink-0">
                                            @if ($primaryPaymentSchedule->is_variable_amount)
                                                Fleksibel
                                            @else
                                                <span class="privacy-balance" data-raw-value="Rp {{ number_format($primaryPaymentSchedule->amount, 0, ',', '.') }}">Rp {{ number_format($primaryPaymentSchedule->amount, 0, ',', '.') }}</span>
                                            @endif
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-muted flex flex-wrap items-center justify-between gap-x-2 gap-y-0.5">
                                        <span>Tempo: <strong class="font-mono text-charcoal">{{ $primaryPaymentSchedule->next_due_date->format('d M Y') }}</strong> ({{ $primaryPaymentSchedule->frequencyLabel() }})</span>
                                        <span>{{ $primaryPaymentSchedule->sourceAccount?->name ?? 'Rekening Fleksibel' }}</span>
                                    </div>
                                    @if ($expenseSchedules->isNotEmpty())
                                        <div class="pt-1.5 border-t border-dashed border-line/60 text-[11px] text-muted flex items-center justify-between gap-2">
                                            <span class="truncate">Langganan via kartu: <strong class="text-charcoal">{{ $expenseSchedules->pluck('name')->take(2)->implode(', ') }}{{ $expenseSchedules->count() > 2 ? ' +' . ($expenseSchedules->count() - 2) : '' }}</strong></span>
                                            <a href="{{ route('recurring.index', ['type' => 'expense']) }}" class="text-forest font-semibold hover:underline shrink-0">Lihat</a>
                                        </div>
                                    @endif
                                </div>
                            @elseif ($expenseSchedules->isNotEmpty())
                                <div class="mt-3 p-2.5 rounded-xl border border-line bg-panel text-[11px] text-muted flex items-center justify-between gap-2">
                                    <span class="truncate">Langganan via kartu ({{ $expenseSchedules->count() }}): <strong class="text-charcoal">{{ $expenseSchedules->pluck('name')->take(2)->implode(', ') }}{{ $expenseSchedules->count() > 2 ? ' +' . ($expenseSchedules->count() - 2) : '' }}</strong></span>
                                    <a href="{{ route('recurring.index', ['type' => 'expense']) }}" class="text-forest font-semibold hover:underline shrink-0">Lihat</a>
                                </div>
                            @endif
                        </div>

                        <!-- Actions Bar -->
                        <div class="mt-4 pt-3 border-t border-line space-y-2.5">
                            @if (!$account->isArchived())
                                <div class="grid {{ $liability > 0 ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
                                    @if ($liability > 0)
                                        @php
                                            $pendingForPayBill = $account->installmentPlans
                                                ->where('status', 'active')
                                                ->flatMap(fn ($p) => $p->installments->where('status', 'pending'))
                                                ->sortBy([['due_date', 'asc'], ['id', 'asc']])
                                                ->values()
                                                ->map(fn ($i) => [
                                                    'id' => $i->id,
                                                    'due_date' => $i->due_date->toDateString(),
                                                    'principal_amount' => (float) $i->principal_amount,
                                                    'contractual_total' => round((float) $i->principal_amount + (float) $i->interest_amount + (float) $i->fee_amount, 2),
                                                ]);
                                        @endphp
                                        <button 
                                            type="button" 
                                            onclick="openPayBillModal({{ $account->id }}, '{{ addslashes($account->name) }}', {{ $statement['total_pending'] }}, '{{ $statement['formatted_total_pending'] }}', {{ $account->totalPayableLiability() }}, '{{ $account->formatted_payable_liability }}', {{ json_encode($statement['installments']->where('status', 'pending')->pluck('id')->values()) }}, '{{ $account->late_interest_type ?? 'none' }}', {{ (float) ($account->late_interest_rate ?? 0) }}, {{ (int) ($account->late_grace_days ?? 0) }}, {{ json_encode($pendingForPayBill) }})" 
                                            class="w-full min-h-[40px] sm:min-h-[36px] px-3 py-1.5 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer shadow-xs inline-flex items-center justify-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-forest/50"
                                        >
                                            <span>Bayar Tagihan</span>
                                        </button>
                                    @endif
                                    <a 
                                        href="{{ route('credit.purchases.create', ['credit_account_id' => $account->id]) }}" 
                                        class="w-full min-h-[40px] sm:min-h-[36px] px-3 py-1.5 {{ $liability > 0 ? 'border border-line bg-panel text-charcoal hover:bg-cream' : 'bg-forest text-white hover:bg-forest-hover' }} rounded-lg text-xs font-bold transition inline-flex items-center justify-center gap-1.5 shadow-xs focus:outline-none focus:ring-2 focus:ring-forest/50"
                                        title="{{ $isLoanAccount ? 'Catat pencairan atau cicilan pinjaman baru' : 'Catat belanja transaksi menggunakan kartu ini' }}"
                                    >
                                        <span>{{ $isLoanAccount ? '+ Catat Cicilan' : '+ Belanja' }}</span>
                                    </a>
                                </div>
                            @endif

                            <!-- Secondary Utilities (Edit, Kelola Limit, Jadwal, Arsip) -->
                            <div class="flex items-center justify-between gap-2 text-xs pt-0.5">
                                <div class="flex items-center gap-2.5 text-muted flex-wrap">
                                    <button 
                                        type="button" 
                                        onclick="openEditCreditAccountModal({{ json_encode($account) }})" 
                                        class="hover:text-charcoal font-semibold py-1 min-h-[36px] inline-flex items-center cursor-pointer transition focus:outline-none focus:underline"
                                    >
                                        Edit
                                    </button>
                                    @if ($usesCreditLimit && ! $account->isArchived())
                                        @php
                                            $isSharedNoSub = $account->isSharedFacility() && ($account->sub_limit === null || $account->sub_limit <= 0);
                                        @endphp
                                        <span class="text-line select-none">•</span>
                                        <button
                                            type="button"
                                            onclick="openLimitManagerModal({ kind: 'account', id: {{ $account->id }}, name: '{{ addslashes($account->name) }}', isSharedNoSub: {{ $isSharedNoSub ? 'true' : 'false' }}, facilityName: '{{ addslashes($account->creditFacility?->name ?? '') }}', permanentLimit: {{ $account->permanentLimit() }}, temporaryLimit: {{ (float) ($account->temporary_limit ?? 0) }}, hasActiveTemp: {{ $account->hasActiveTemporaryLimit() ? 'true' : 'false' }}, startsAt: '{{ $account->temporary_limit_starts_at?->toDateString() ?? '' }}', expiresAt: '{{ $account->temporary_limit_expires_at?->toDateString() ?? '' }}', tempNotes: '{{ addslashes($account->temporary_limit_notes ?? '') }}', currentLiability: {{ $liability }} })"
                                            class="text-forest hover:underline font-semibold py-1 min-h-[36px] inline-flex items-center cursor-pointer transition focus:outline-none focus:underline"
                                        >
                                            Kelola Limit
                                        </button>
                                    @endif
                                    @if ($primaryPaymentSchedule)
                                        <span class="text-line select-none">•</span>
                                        <a 
                                            href="{{ route('recurring.show', $primaryPaymentSchedule) }}" 
                                            class="text-forest hover:underline font-semibold py-1 min-h-[36px] inline-flex items-center transition focus:outline-none focus:underline"
                                            title="Lihat atau catat jadwal pembayaran tagihan kartu ini"
                                        >
                                            Lihat Jadwal
                                        </a>
                                    @elseif (!$account->isArchived())
                                        <span class="text-line select-none">•</span>
                                        <a 
                                            href="{{ route('recurring.create', ['type' => 'credit_payment', 'credit_account_id' => $account->id]) }}" 
                                            class="text-forest hover:underline font-semibold py-1 min-h-[36px] inline-flex items-center transition focus:outline-none focus:underline"
                                            title="Buat jadwal rutin bulanan untuk membayar tagihan kartu ini"
                                        >
                                            Jadwalkan Bayar
                                        </a>
                                    @endif
                                </div>

                                @if ($account->isArchived())
                                    <form method="POST" action="{{ route('credit.accounts.unarchive', $account) }}">
                                        @csrf
                                        <button type="submit" class="text-forest hover:text-forest-hover font-semibold py-1 min-h-[36px] inline-flex items-center cursor-pointer transition focus:outline-none focus:underline">
                                            Aktifkan Kembali
                                        </button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('credit.accounts.destroy', $account) }}" data-confirm-title="Arsipkan Akun Kredit" data-confirm-message="Arsipkan akun kredit ini? Data historis tetap tersimpan." data-confirm-ok="Ya, Arsipkan">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red hover:text-red/80 font-semibold py-1 min-h-[36px] inline-flex items-center cursor-pointer transition focus:outline-none focus:underline">
                                            Arsipkan
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($limitHistories->isNotEmpty())
                <div class="mt-8 panel-card p-5">
                    <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                        <div>
                            <h3 class="font-serif text-base text-charcoal font-medium">Riwayat Perubahan Limit</h3>
                            <p class="text-xs text-muted">Catatan Upgrade, Downgrade, dan Extra Limit akun kartu maupun plafon gabungan.</p>
                        </div>
                        <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-cream border border-line text-muted">{{ $limitHistories->count() }} Catatan Terbaru</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-line text-[11px] text-muted uppercase tracking-wider">
                                    <th class="py-2 pr-3 font-semibold">Tanggal</th>
                                    <th class="py-2 px-3 font-semibold">Akun / Fasilitas</th>
                                    <th class="py-2 px-3 font-semibold">Jenis Perubahan</th>
                                    <th class="py-2 px-3 font-semibold text-right">Limit Lama &rarr; Baru</th>
                                    <th class="py-2 px-3 font-semibold text-right">Selisih</th>
                                    <th class="py-2 pl-3 font-semibold">Keterangan / Masa Berlaku</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line/60">
                                @foreach ($limitHistories as $hist)
                                    @php
                                        $badgeCls = match ($hist->change_type) {
                                            'upgrade' => 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/20',
                                            'downgrade' => 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/20',
                                            'extra_limit' => 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/20',
                                            default => 'bg-muted/10 text-muted border-line',
                                        };
                                    @endphp
                                    <tr class="hover:bg-cream/30 transition">
                                        <td class="py-2.5 pr-3 whitespace-nowrap font-mono text-muted">{{ $hist->effective_date?->format('d M Y') }}</td>
                                        <td class="py-2.5 px-3 font-semibold text-charcoal whitespace-nowrap">
                                            {{ $hist->targetName() }}
                                            @if ($hist->creditFacility && ! $hist->creditAccount)
                                                <span class="text-[10px] text-muted font-normal">(Fasilitas)</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 whitespace-nowrap">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeCls }}">
                                                {{ $hist->changeTypeLabel() }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 px-3 text-right whitespace-nowrap font-mono">
                                            <span class="text-muted privacy-balance" data-raw-value="{{ $hist->formatted_previous_limit }}">{{ $hist->formatted_previous_limit }}</span>
                                            <span class="mx-1 text-muted">&rarr;</span>
                                            <span class="font-bold text-charcoal privacy-balance" data-raw-value="{{ $hist->formatted_new_limit }}">{{ $hist->formatted_new_limit }}</span>
                                        </td>
                                        <td class="py-2.5 px-3 text-right whitespace-nowrap font-mono font-bold {{ $hist->delta_amount >= 0 ? 'text-forest' : 'text-red' }}">
                                            <span class="privacy-balance" data-raw-value="{{ $hist->formatted_delta_amount }}">{{ $hist->formatted_delta_amount }}</span>
                                        </td>
                                        <td class="py-2.5 pl-3 text-muted">
                                            @if ($hist->change_type === 'extra_limit' && ($hist->starts_at || $hist->expires_at))
                                                <span class="text-[11px] font-mono block text-charcoal">
                                                    Berlaku: {{ $hist->starts_at?->format('d M Y') ?? 'Langsung' }} &ndash; {{ $hist->expires_at?->format('d M Y') ?? 'Tanpa batas' }}
                                                </span>
                                            @endif
                                            @if ($hist->notes)
                                                <span class="text-[11px]">{{ $hist->notes }}</span>
                                            @elseif (! $hist->starts_at && ! $hist->expires_at)
                                                <span class="text-[11px] text-muted/70">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif

    <!-- Tab 2: Cicilan Berjalan -->
    @elseif ($tab === 'plans')
        <!-- Filter & Search Toolbar -->
        <div class="mb-4 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 bg-panel p-3.5 rounded-xl border border-line shadow-xs">
            <form method="GET" action="{{ route('credit.index') }}" class="flex flex-wrap items-center gap-2 flex-1">
                <input type="hidden" name="tab" value="plans">
                <div class="relative flex-1 min-w-[180px]">
                    <input 
                        type="text" 
                        name="search" 
                        value="{{ $planSearch }}" 
                        placeholder="Cari nama barang atau cicilan..." 
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                </div>
                <div class="w-full sm:w-auto min-w-[160px]">
                    <select 
                        name="account_id" 
                        onchange="this.form.submit()" 
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer"
                    >
                        <option value="">-- Semua Akun Kredit --</option>
                        @foreach ($creditAccounts as $acc)
                            <option value="{{ $acc->id }}" {{ $selectedAccountFilter == $acc->id ? 'selected' : '' }}>
                                {{ $acc->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="min-h-[36px] px-3.5 py-1.5 bg-forest text-white font-bold rounded-lg text-xs hover:bg-forest-hover transition cursor-pointer shadow-xs">
                    Cari
                </button>
                @if ($planSearch || $selectedAccountFilter)
                    <a href="{{ route('credit.index', ['tab' => 'plans']) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 border border-line text-muted hover:text-charcoal font-semibold rounded-lg text-xs bg-panel transition">
                        Reset Filter
                    </a>
                @endif
            </form>
        </div>

        @if ($activePlans->isEmpty())
            <div class="panel-card p-12 text-center">
                <div class="text-4xl mb-3">📋</div>
                <h3 class="font-serif text-lg text-charcoal font-medium mb-1">Tidak Ada Cicilan Aktif</h3>
                <p class="text-xs text-muted max-w-md mx-auto mb-5">
                    @if ($planSearch || $selectedAccountFilter)
                        Tidak ada transaksi cicilan yang sesuai dengan filter pencarian.
                    @else
                        Semua transaksi cicilan Anda telah lunas atau Anda belum mencatat pembelian dengan kartu kredit/paylater.
                    @endif
                </p>
                <a 
                    href="{{ route('credit.purchases.create') }}" 
                    class="min-h-[44px] inline-flex items-center gap-1.5 px-4 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer shadow-xs"
                >
                    Catat Pembelian Cicilan Baru
                </a>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($activePlans as $plan)
                    @php
                        $paidCount = $plan->installments->where('status', 'paid')->count();
                        $totalCount = $plan->installments->count();
                        $percent = $plan->total_amount > 0 ? min(100, round(($plan->paidPrincipal() / $plan->total_amount) * 100)) : 0;
                        $nextPending = $plan->installments->where('status', 'pending')->first();
                    @endphp
                    <div class="panel-card p-5">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="text-xs font-bold text-forest bg-forest/10 px-2 py-0.5 rounded">
                                        {{ $plan->creditAccount->name }}
                                    </span>
                                    <span class="text-xs text-muted">
                                        Kategori: <strong class="text-charcoal">{{ $plan->category->name }}</strong>
                                    </span>
                                    @if ($nextPending && $nextPending->isOverdue())
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-red/15 text-red">
                                            ⚠️ Terlambat {{ $nextPending->daysOverdue() }} hari
                                        </span>
                                    @elseif ($nextPending && $nextPending->isDueToday())
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-500/20 text-amber-700 dark:text-amber-300">
                                            ⚡ Jatuh Tempo Hari Ini
                                        </span>
                                    @elseif ($nextPending && $nextPending->isDueSoon())
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                            ⏳ Segera
                                        </span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <h3 class="font-serif text-lg text-charcoal font-medium truncate">
                                        {{ $plan->name }}
                                    </h3>
                                    <button
                                        type="button"
                                        data-plan-id="{{ $plan->id }}"
                                        data-plan-name="{{ $plan->name }}"
                                        data-plan-notes="{{ $plan->notes ?? '' }}"
                                        data-redirect-to="index"
                                        data-tab="plans"
                                        data-q="{{ $planSearch ?? '' }}"
                                        data-account-id="{{ $selectedAccountFilter ?? '' }}"
                                        onclick="window.openEditPlanNameModal(this)"
                                        class="w-11 h-11 sm:w-7 sm:h-7 -my-1.5 sm:my-0 rounded-lg border border-transparent hover:border-line text-muted hover:text-forest hover:bg-cream transition inline-flex items-center justify-center shrink-0 cursor-pointer"
                                        title="Edit nama cicilan"
                                        aria-label="Edit nama {{ $plan->name }}"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125" />
                                        </svg>
                                    </button>
                                </div>
                                <div class="text-xs text-muted mt-1 flex flex-wrap items-center gap-3">
                                    <span>Mulai: {{ $plan->start_date->format('d M Y') }}</span>
                                    <span>•</span>
                                    <span>Tenor: <strong>{{ $plan->tenor }} bulan</strong></span>
                                    @if ((float) $plan->interest_rate > 0)
                                        <span>•</span>
                                        <span>Bunga: <strong>{{ $plan->formatted_interest_rate }}/bln</strong></span>
                                    @endif
                                    <span>•</span>
                                    <span>Progress: <strong>{{ $paidCount }} / {{ $totalCount }} lunas</strong> ({{ $percent }}%)</span>
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row sm:items-center gap-4 border-t md:border-t-0 md:border-l border-line pt-4 md:pt-0 md:pl-6">
                                <div class="text-right sm:text-left">
                                    <div class="text-[11px] text-muted uppercase tracking-wider font-semibold">Sisa Pokok</div>
                                    <div class="font-serif text-xl font-bold text-amber-600 dark:text-amber-400">
                                        <span class="privacy-balance" data-raw-value="{{ $plan->formatted_remaining }}">{{ $plan->formatted_remaining }}</span>
                                    </div>
                                    <div class="text-[11px] text-muted">
                                        Total: <span class="privacy-balance" data-raw-value="{{ $plan->formatted_total_amount }}">{{ $plan->formatted_total_amount }}</span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($nextPending && $nextPending->isPending())
                                        <x-direct-reminder-button
                                            source-type="installment"
                                            :source-id="$nextPending->id"
                                            source-label="Cicilan"
                                            :source-subtitle="$plan->name . ' (#' . $nextPending->installment_number . '/' . $plan->tenor . ') - ' . $plan->creditAccount->name"
                                            :title="'Cicilan ' . $plan->name . ' (#' . $nextPending->installment_number . '/' . $plan->tenor . ')'"
                                            :amount="$nextPending->total_amount + $nextPending->estimatedLateInterest()"
                                            :due-date="$nextPending->due_date->toDateString()"
                                            :due-date-label="$nextPending->due_date->translatedFormat('d M Y')"
                                            frequency="once"
                                            :notes="'Pengingat cicilan ' . $plan->name . ' termin ke-' . $nextPending->installment_number . ' dari ' . $plan->tenor . ' jatuh tempo ' . $nextPending->due_date->translatedFormat('d M Y') . '.'"
                                            :linked-reminder="($linkedInstallmentReminders ?? collect())->get($nextPending->id)"
                                            variant="default"
                                        />
                                    @endif
                                    <a 
                                        href="{{ route('credit.plans.show', $plan) }}" 
                                        class="min-h-[44px] inline-flex items-center justify-center gap-1.5 px-4 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer shadow-xs whitespace-nowrap"
                                    >
                                        <span>Detail & Bayar</span>
                                        <span>→</span>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Progress Bar Plan -->
                        <div class="w-full bg-cream rounded-full h-1.5 mt-4 overflow-hidden border border-line/40">
                            <div class="h-full bg-forest rounded-full transition-all duration-300" style="width: {{ $percent }}%"></div>
                        </div>

                        @if ($nextPending)
                            <div class="mt-3 text-xs bg-panel p-2.5 rounded-lg border border-line/60 flex items-center justify-between">
                                <span class="text-muted">
                                    Jatuh tempo berikutnya: <strong class="text-charcoal">{{ $nextPending->due_date->format('d M Y') }}</strong> (Cicilan #{{ $nextPending->installment_number }})
                                </span>
                                <span class="font-semibold text-charcoal privacy-balance" data-raw-value="{{ $nextPending->formatted_principal }}">
                                    {{ $nextPending->formatted_principal }}
                                </span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

    <!-- Tab 3: Riwayat Selesai -->
    @elseif ($tab === 'history')
        @if ($completedPlans->isEmpty())
            <div class="panel-card p-12 text-center">
                <div class="text-4xl mb-3">📁</div>
                <h3 class="font-serif text-lg text-charcoal font-medium mb-1">Belum Ada Riwayat Cicilan</h3>
                <p class="text-xs text-muted max-w-md mx-auto">
                    Cicilan yang telah lunas seluruhnya atau dibatalkan akan dirangkum di sini sebagai arsip histori.
                </p>
            </div>
        @else
            <div class="space-y-3">
                @foreach ($completedPlans as $plan)
                    <div class="panel-card p-4 flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="text-xs px-2 py-0.5 rounded font-bold shrink-0 {{ $plan->isCompleted() ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-muted/20 text-muted' }}">
                                    {{ $plan->isCompleted() ? 'Lunas' : 'Dibatalkan' }}
                                </span>
                                <h4 class="font-semibold text-sm text-charcoal truncate">{{ $plan->name }}</h4>
                                <button
                                    type="button"
                                    data-plan-id="{{ $plan->id }}"
                                    data-plan-name="{{ $plan->name }}"
                                    data-plan-notes="{{ $plan->notes ?? '' }}"
                                    data-redirect-to="index"
                                    data-tab="history"
                                    onclick="window.openEditPlanNameModal(this)"
                                    class="w-11 h-11 sm:w-7 sm:h-7 -my-1.5 sm:my-0 rounded-lg border border-transparent hover:border-line text-muted hover:text-forest hover:bg-cream transition inline-flex items-center justify-center shrink-0 cursor-pointer"
                                    title="Edit nama cicilan"
                                    aria-label="Edit nama {{ $plan->name }}"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125" />
                                    </svg>
                                </button>
                            </div>
                            <div class="text-xs text-muted mt-1">
                                {{ $plan->creditAccount->name }} • {{ $plan->tenor }} bulan • Total <span class="privacy-balance" data-raw-value="{{ $plan->formatted_total_amount }}">{{ $plan->formatted_total_amount }}</span>
                            </div>
                        </div>
                        <a 
                            href="{{ route('credit.plans.show', $plan) }}" 
                            class="min-h-[38px] inline-flex items-center px-3 py-1.5 border border-line rounded-lg text-xs font-semibold text-charcoal bg-panel hover:bg-cream transition"
                        >
                            Lihat Arsip
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    <!-- Modal Tambah / Edit Akun Kredit -->
    <div id="creditAccountModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" onclick="if (event.target === this) closeCreditAccountModal()" class="hidden fixed inset-0 z-50 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto bg-charcoal/60">
        <div class="panel-card bg-panel w-full max-w-md rounded-2xl border border-line shadow-2xl p-4 sm:p-6 relative my-3 sm:my-0 max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                <h3 id="modalTitle" class="font-serif text-lg text-charcoal font-medium">Tambah Akun Kredit</h3>
                <button type="button" onclick="closeCreditAccountModal()" class="w-11 h-11 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-muted hover:text-charcoal hover:bg-cream cursor-pointer shrink-0" aria-label="Tutup modal">✕</button>
            </div>

            <form id="creditAccountForm" method="POST" action="{{ route('credit.accounts.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div>
                    <label for="credit_account_name" class="block text-xs font-semibold text-charcoal mb-1">Nama Kartu / Layanan Kredit</label>
                    <input 
                        type="text" 
                        name="name" 
                        id="credit_account_name" 
                        required 
                        placeholder="Contoh: BCA Everyday Card, Mandiri Livin, SPayLater"
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                </div>

                <div>
                    <label for="credit_account_type" class="block text-xs font-semibold text-charcoal mb-1">Tipe Kredit</label>
                    <select 
                        name="type" 
                        id="credit_account_type" 
                        required 
                        onchange="toggleCreditAccountTypeFields(this.value)"
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer"
                    >
                        <option value="credit_card">Kartu Kredit (Credit Card)</option>
                        <option value="paylater">PayLater</option>
                        <option value="loan">Pinjaman / Cicilan Tunai</option>
                    </select>
                </div>

                <div id="loanLimitOptionBox" class="hidden p-3 rounded-xl border border-line bg-cream/30 space-y-2">
                    <label class="block text-xs font-bold text-charcoal">Opsi Limit Pinjaman</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label for="loan_has_limit_0" class="flex items-start gap-2.5 p-2.5 rounded-lg border border-line bg-surface cursor-pointer hover:border-forest/50 transition min-h-[44px]">
                            <input type="radio" id="loan_has_limit_0" name="has_limit" value="0" checked onchange="onLoanLimitOptionChange()" class="mt-0.5 text-forest focus:ring-forest">
                            <span class="text-xs leading-snug">
                                <span class="block font-bold text-charcoal">Non-Limit</span>
                                <span class="text-[11px] text-muted">Tanpa plafon berulang. Fokus progres cicilan.</span>
                            </span>
                        </label>
                        <label for="loan_has_limit_1" class="flex items-start gap-2.5 p-2.5 rounded-lg border border-line bg-surface cursor-pointer hover:border-forest/50 transition min-h-[44px]">
                            <input type="radio" id="loan_has_limit_1" name="has_limit" value="1" onchange="onLoanLimitOptionChange()" class="mt-0.5 text-forest focus:ring-forest">
                            <span class="text-xs leading-snug">
                                <span class="block font-bold text-charcoal">Dengan Limit</span>
                                <span class="text-[11px] text-muted">Menggunakan plafon kredit &amp; sisa limit.</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div id="loanNoLimitNotice" class="hidden p-3 rounded-xl border border-line bg-cream/40 text-xs text-muted">
                    Akun pinjaman non-limit tidak menggunakan plafon belanja berulang. Anda dapat langsung mencatat rincian pinjaman dan jadwal angsurannya tanpa perlu mengisi batas limit.
                </div>

                <!-- Model Plafon Limit: Mandiri vs Fasilitas Gabungan -->
                <div id="creditLimitConfigSection" class="p-3 rounded-xl border border-line bg-cream/30 space-y-2.5">
                    <label class="block text-xs font-bold text-charcoal">Tipe Plafon Limit</label>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <label class="flex items-center gap-2 p-2.5 rounded-lg border border-line bg-panel cursor-pointer hover:border-forest transition">
                            <input type="radio" name="limit_mode" value="standalone" id="limit_mode_standalone" checked onchange="toggleLimitMode(this.value)">
                            <div>
                                <span class="font-semibold block text-charcoal">Limit Mandiri</span>
                                <span class="text-[10px] text-muted">Kartu terpisah</span>
                            </div>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-lg border border-line bg-panel cursor-pointer hover:border-forest transition">
                            <input type="radio" name="limit_mode" value="facility" id="limit_mode_facility" onchange="toggleLimitMode(this.value)">
                            <div>
                                <span class="font-semibold block text-charcoal">Limit Gabungan</span>
                                <span class="text-[10px] text-muted">Fasilitas bersama</span>
                            </div>
                        </label>
                    </div>

                    <!-- Input untuk Limit Mandiri -->
                    <div id="standalone_limit_container">
                        <label for="credit_account_limit" class="block text-xs font-semibold text-charcoal mb-1">Batas Limit Kredit (Rp)</label>
                        <input 
                            type="number" 
                            name="credit_limit" 
                            id="credit_account_limit" 
                            required 
                            min="0"
                            step="any"
                            placeholder="Contoh: 15000000"
                            class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                            onfocus="this.select()"
                        >
                        <span class="text-[10px] text-muted">Limit mandiri kartu/paylater ini.</span>
                    </div>

                    <!-- Input untuk Limit Gabungan -->
                    <div id="facility_limit_container" class="hidden space-y-2 pt-2 border-t border-line/60">
                        <div>
                            <label for="credit_account_facility_id" class="block text-xs font-semibold text-charcoal mb-1">
                                Pilih Grup Limit Gabungan
                            </label>
                            <select 
                                name="credit_facility_id" 
                                id="credit_account_facility_id" 
                                class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer"
                            >
                                <option value="">-- Pilih Grup Limit --</option>
                                @foreach ($creditFacilities as $fac)
                                    <option value="{{ $fac->id }}">
                                        {{ $fac->name }} (Plafon: {{ $fac->formatted_total_limit }})
                                    </option>
                                @endforeach
                            </select>
                            <span class="text-[10px] text-muted block mt-0.5">
                                Belum ada grup limit? Klik tombol "Limit Gabungan" di kanan atas halaman untuk membuatnya terlebih dahulu.
                            </span>
                        </div>

                        <div>
                            <label for="credit_account_sub_limit" class="block text-xs font-semibold text-charcoal mb-1">
                                Sub-limit Kartu Ini (Opsional, Rp)
                            </label>
                            <input 
                                type="number" 
                                name="sub_limit" 
                                id="credit_account_sub_limit" 
                                min="0"
                                step="any"
                                placeholder="Kosongkan jika kartu memakai limit penuh bersama"
                                class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                            >
                            <span class="text-[10px] text-muted">Bisa diisi jika ini kartu pendamping yang memiliki plafon maksimal terpisah.</span>
                        </div>
                    </div>

                    <!-- Temporary Limit Opsional -->
                    <div class="pt-2.5 border-t border-line/60 space-y-2">
                        <div class="text-xs font-semibold text-charcoal">Temporary Limit / Limit Sementara <span class="text-muted font-normal">(Opsional)</span></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="credit_account_temporary_limit" class="block text-[11px] font-semibold text-charcoal mb-1">
                                    Nominal Tambahan Limit (Rp)
                                </label>
                                <input 
                                    type="number" 
                                    name="temporary_limit" 
                                    id="credit_account_temporary_limit" 
                                    min="0"
                                    step="any"
                                    placeholder="0"
                                    class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                                    onfocus="this.select()"
                                >
                            </div>
                            <div>
                                <label for="credit_account_temporary_limit_expires_at" class="block text-[11px] font-semibold text-charcoal mb-1">
                                    Berlaku Hingga Tanggal
                                </label>
                                <input 
                                    type="date" 
                                    name="temporary_limit_expires_at" 
                                    id="credit_account_temporary_limit_expires_at" 
                                    class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer"
                                >
                            </div>
                        </div>
                        <span class="text-[10px] text-muted block">Limit sementara otomatis ditambahkan ke Batas Limit selama belum melewati tanggal berakhir.</span>
                    </div>
                </div>

                <div class="p-3.5 rounded-xl border border-line bg-cream/30 space-y-2.5">
                    <div>
                        <div class="text-xs font-bold text-charcoal">Siklus Penagihan & Jatuh Tempo</div>
                        <p class="text-[11px] text-muted">
                            Jadwal tanggal cetak tagihan bulanan dan tanggal batas akhir pembayaran.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="credit_account_billing_cycle" class="block text-xs font-semibold text-charcoal mb-1">
                                Tgl Cetak Tagihan (Terbit)
                            </label>
                            <input 
                                type="number" 
                                name="billing_cycle_day" 
                                id="credit_account_billing_cycle" 
                                min="1" 
                                max="31"
                                placeholder="Contoh: 20"
                                class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                            >
                            <span class="text-[10px] text-muted block mt-0.5">Tgl 1-31 cut-off tagihan bulanan</span>
                        </div>
                        <div>
                            <label for="credit_account_due_day" class="block text-xs font-semibold text-charcoal mb-1">
                                Tgl Jatuh Tempo
                            </label>
                            <input 
                                type="number" 
                                name="due_day" 
                                id="credit_account_due_day" 
                                min="1" 
                                max="31"
                                placeholder="Contoh: 10"
                                class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                            >
                            <span class="text-[10px] text-muted block mt-0.5">Tgl 1-31 batas akhir bayar</span>
                        </div>
                    </div>
                </div>

                @include('partials._late-interest-fields', [
                    'prefix' => 'credit_account_late_interest',
                    'typeValue' => 'none',
                    'rateValue' => 0,
                    'graceValue' => 0,
                    'subtitle' => 'Jika pembayaran cicilan atau tagihan kartu melewati tanggal jatuh tempo, bunga keterlambatan otomatis dihitung.',
                ])

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-4 border-t border-line">
                    <button 
                        type="button" 
                        onclick="closeCreditAccountModal()" 
                        class="w-full sm:w-auto min-h-[44px] px-4 py-2 border border-line rounded-lg text-xs font-bold text-muted hover:text-charcoal bg-panel transition cursor-pointer"
                    >
                        Batal
                    </button>
                    <button 
                        type="submit" 
                        id="btnSaveCreditAccount"
                        class="w-full sm:w-auto min-h-[44px] px-5 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer flex items-center justify-center gap-2"
                    >
                        <span id="btnSaveCreditAccountText">Simpan Akun Kredit</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Fasilitas Limit Gabungan -->
    <div id="creditFacilityModal" role="dialog" aria-modal="true" aria-labelledby="facilityModalTitle" onclick="if (event.target === this) closeCreditFacilityModal()" class="hidden fixed inset-0 z-50 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto bg-charcoal/60">
        <div class="panel-card bg-panel w-full max-w-md rounded-2xl border border-line shadow-2xl p-4 sm:p-6 relative my-3 sm:my-0 max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                <h3 id="facilityModalTitle" class="font-serif text-lg text-charcoal font-medium">Fasilitas Limit Gabungan</h3>
                <button type="button" onclick="closeCreditFacilityModal()" class="w-11 h-11 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-muted hover:text-charcoal hover:bg-cream cursor-pointer shrink-0" aria-label="Tutup modal">✕</button>
            </div>

            <form id="creditFacilityForm" method="POST" action="{{ route('credit.facilities.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_method" id="facilityFormMethod" value="POST">

                <div>
                    <label for="credit_facility_name" class="block text-xs font-semibold text-charcoal mb-1">Nama Fasilitas Kredit</label>
                    <input 
                        type="text" 
                        name="name" 
                        id="credit_facility_name" 
                        required 
                        placeholder="Contoh: BCA Combined Facility, Mandiri Shared Line"
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                    <span class="text-[10px] text-muted">Nama bank atau grup limit gabungan yang menaungi beberapa kartu.</span>
                </div>

                <div>
                    <label for="credit_facility_limit" class="block text-xs font-semibold text-charcoal mb-1">Total Plafon Limit Gabungan (Rp)</label>
                    <input 
                        type="number" 
                        name="total_limit" 
                        id="credit_facility_limit" 
                        required 
                        min="0"
                        step="any"
                        placeholder="Contoh: 30000000"
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest font-mono"
                        onfocus="this.select()"
                    >
                    <span class="text-[10px] text-muted">Total limit riil yang diberikan bank untuk seluruh kartu dalam fasilitas ini.</span>
                </div>

                <div>
                    <label for="credit_facility_notes" class="block text-xs font-semibold text-charcoal mb-1">Catatan (Opsional)</label>
                    <textarea 
                        name="notes" 
                        id="credit_facility_notes" 
                        rows="2"
                        placeholder="Catatan tambahan..."
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    ></textarea>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-4 border-t border-line">
                    <button 
                        type="button" 
                        onclick="closeCreditFacilityModal()" 
                        class="w-full sm:w-auto min-h-[44px] px-4 py-2 border border-line rounded-lg text-xs font-bold text-muted hover:text-charcoal bg-panel transition cursor-pointer"
                    >
                        Batal
                    </button>
                    <button 
                        type="submit" 
                        id="btnSaveCreditFacility"
                        class="w-full sm:w-auto min-h-[44px] px-5 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer flex items-center justify-center gap-2"
                    >
                        <span id="btnSaveCreditFacilityText">Simpan Fasilitas</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kelola Limit: New Limit (Upgrade / Downgrade) & Advanced Limit (Extra Limit) -->
    <div id="limitManagerModal" role="dialog" aria-modal="true" aria-labelledby="limitManagerModalTitle" onclick="if (event.target === this) closeLimitManagerModal()" class="hidden fixed inset-0 z-50 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto bg-charcoal/60">
        <div class="panel-card bg-panel w-full max-w-lg rounded-2xl border border-line shadow-2xl p-4 sm:p-6 relative my-3 sm:my-0 max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                <div class="min-w-0">
                    <h3 id="limitManagerModalTitle" class="font-serif text-lg text-charcoal font-medium truncate">Kelola Limit</h3>
                    <p id="limitManagerSubtitle" class="text-xs text-muted truncate"></p>
                </div>
                <button type="button" onclick="closeLimitManagerModal()" class="w-11 h-11 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-muted hover:text-charcoal hover:bg-cream cursor-pointer shrink-0" aria-label="Tutup modal">✕</button>
            </div>

            <!-- Ringkasan Limit Saat Ini -->
            <div class="grid grid-cols-3 gap-2 p-3 rounded-xl border border-line bg-cream/40 text-xs mb-4">
                <div>
                    <span class="text-[10px] text-muted uppercase font-bold block">Limit Permanen</span>
                    <span id="lmCurrentPermanent" class="font-mono font-bold text-charcoal">Rp 0</span>
                </div>
                <div>
                    <span class="text-[10px] text-muted uppercase font-bold block">Extra Limit</span>
                    <span id="lmCurrentExtra" class="font-mono font-bold text-emerald-700 dark:text-emerald-400">Rp 0</span>
                </div>
                <div>
                    <span class="text-[10px] text-muted uppercase font-bold block">Terpakai</span>
                    <span id="lmCurrentLiability" class="font-mono font-bold text-amber-600 dark:text-amber-400">Rp 0</span>
                </div>
            </div>

            <!-- Tab Switcher -->
            <div class="grid grid-cols-2 gap-1.5 p-1 rounded-xl bg-cream border border-line mb-4 text-xs font-bold">
                <button type="button" id="lmTabNewBtn" onclick="switchLimitManagerTab('new')" class="py-2 px-3 rounded-lg bg-forest text-white transition cursor-pointer">
                    New Limit (Upgrade/Downgrade)
                </button>
                <button type="button" id="lmTabExtraBtn" onclick="switchLimitManagerTab('extra')" class="py-2 px-3 rounded-lg text-muted hover:text-charcoal transition cursor-pointer">
                    Advanced Limit (Extra)
                </button>
            </div>

            <!-- TAB 1: NEW LIMIT (UPGRADE / DOWNGRADE) -->
            <form id="newLimitForm" method="POST" action="" class="space-y-4">
                @csrf
                <input type="hidden" name="action_type" id="nl_action_type" value="upgrade">
                <input type="hidden" name="input_mode" id="nl_input_mode" value="target">

                <div id="nlSharedNotice" class="hidden p-2.5 rounded-lg border border-sky-500/30 bg-sky-50/70 dark:bg-sky-950/20 text-[11px] text-sky-800 dark:text-sky-300">
                    Kartu ini memakai plafon Limit Gabungan tanpa sub-limit. Perubahan New Limit akan memperbarui total plafon fasilitas <strong id="nlSharedFacilityName"></strong>.
                </div>

                <div class="grid grid-cols-2 gap-2 text-xs">
                    <button type="button" id="nlBtnUpgrade" onclick="setNewLimitAction('upgrade')" class="p-2.5 rounded-lg border border-forest bg-forest/10 text-forest font-bold transition cursor-pointer text-left">
                        <span class="block">↑ Upgrade Limit</span>
                        <span class="text-[10px] font-normal text-muted">Naikkan limit permanen</span>
                    </button>
                    <button type="button" id="nlBtnDowngrade" onclick="setNewLimitAction('downgrade')" class="p-2.5 rounded-lg border border-line bg-panel text-charcoal font-bold transition cursor-pointer text-left">
                        <span class="block">↓ Downgrade Limit</span>
                        <span class="text-[10px] font-normal text-muted">Turunkan limit permanen</span>
                    </button>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label id="nlAmountLabel" for="nl_amount_input" class="block text-xs font-semibold text-charcoal">
                            Target Limit Baru Permanen (Rp) <span class="text-red">*</span>
                        </label>
                        <div class="inline-flex rounded-md border border-line overflow-hidden text-[10px] font-bold">
                            <button type="button" id="nlModeTargetBtn" onclick="setNewLimitInputMode('target')" class="px-2 py-0.5 bg-forest text-white cursor-pointer">Target Baru</button>
                            <button type="button" id="nlModeDeltaBtn" onclick="setNewLimitInputMode('delta')" class="px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer">Nominal +/-</button>
                        </div>
                    </div>
                    <input
                        type="number"
                        id="nl_amount_input"
                        required
                        min="0"
                        step="any"
                        oninput="recalculateNewLimitPreview()"
                        onfocus="this.select()"
                        class="w-full px-3 py-2.5 text-sm border border-line rounded-lg bg-panel text-charcoal font-mono font-bold focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                    <input type="hidden" name="new_limit" id="nl_hidden_new_limit" value="">
                    <input type="hidden" name="adjustment_amount" id="nl_hidden_adjustment_amount" value="">
                </div>

                <!-- Live Preview New Limit -->
                <div class="p-3 rounded-xl border border-line bg-cream/30 text-xs space-y-1.5">
                    <div class="flex justify-between">
                        <span class="text-muted">Perubahan Permanen:</span>
                        <span id="nlPreviewTransition" class="font-mono font-bold text-charcoal">-</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted">Selisih (Delta):</span>
                        <span id="nlPreviewDelta" class="font-mono font-bold text-forest">Rp 0</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted">Estimasi Sisa Limit Baru:</span>
                        <span id="nlPreviewAvailable" class="font-mono font-bold text-forest">Rp 0</span>
                    </div>
                </div>

                <div id="nlOverLimitWarning" class="hidden p-2.5 rounded-lg border border-amber-500/40 bg-amber-50/70 dark:bg-amber-950/20 text-[11px] text-amber-800 dark:text-amber-300">
                    Limit permanen baru berada di bawah kewajiban terpakai saat ini. Sisa limit tersedia akan menjadi <strong>Rp 0 (Over-Limit)</strong>.
                </div>

                <label id="nlResetExtraWrapper" class="hidden items-start gap-2.5 p-2.5 rounded-lg border border-line bg-panel cursor-pointer text-xs">
                    <input type="checkbox" name="reset_extra_limit" id="nl_reset_extra_limit" value="1" onchange="recalculateNewLimitPreview()" class="mt-0.5 rounded border-line text-forest focus:ring-forest">
                    <span>
                        <strong class="block text-charcoal">Reset Extra Limit saat ini (Rp <span id="nlResetExtraAmt">0</span>)</strong>
                        <span class="text-[11px] text-muted">Centang jika kenaikan permanen ini menggantikan Extra Limit sementara yang sedang aktif.</span>
                    </span>
                </label>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="nl_effective_date" class="block text-xs font-semibold text-charcoal mb-1">Tanggal Berlaku</label>
                        <input
                            type="date"
                            name="effective_date"
                            id="nl_effective_date"
                            value="{{ (app('currentSpace') ? app('currentSpace')->now() : now())->toDateString() }}"
                            class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                        >
                    </div>
                    <div>
                        <label for="nl_notes" class="block text-xs font-semibold text-charcoal mb-1">Catatan (Opsional)</label>
                        <input
                            type="text"
                            name="notes"
                            id="nl_notes"
                            placeholder="Contoh: Disetujui naik via CS bank"
                            class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                        >
                    </div>
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-4 border-t border-line">
                    <button type="button" onclick="closeLimitManagerModal()" class="w-full sm:w-auto min-h-[44px] px-4 py-2 border border-line rounded-lg text-xs font-bold text-muted hover:text-charcoal bg-panel transition cursor-pointer">Batal</button>
                    <button type="submit" id="btnSubmitNewLimit" class="w-full sm:w-auto min-h-[44px] px-5 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer">
                        Simpan New Limit
                    </button>
                </div>
            </form>

            <!-- TAB 2: ADVANCED LIMIT (EXTRA LIMIT) -->
            <div id="extraLimitSection" class="hidden space-y-4">
                <form id="extraLimitForm" method="POST" action="" class="space-y-4">
                    @csrf
                    <input type="hidden" name="input_mode" id="el_input_mode" value="delta">

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label id="elAmountLabel" for="el_amount_input" class="block text-xs font-semibold text-charcoal">
                                Tambahan Extra Limit (+Rp) <span class="text-red">*</span>
                            </label>
                            <div class="inline-flex rounded-md border border-line overflow-hidden text-[10px] font-bold">
                                <button type="button" id="elModeDeltaBtn" onclick="setExtraLimitInputMode('delta')" class="px-2 py-0.5 bg-forest text-white cursor-pointer">Tambah (+Rp)</button>
                                <button type="button" id="elModeTotalBtn" onclick="setExtraLimitInputMode('total')" class="px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer">Target Total</button>
                            </div>
                        </div>
                        <input
                            type="number"
                            id="el_amount_input"
                            required
                            min="0.01"
                            step="any"
                            placeholder="Contoh: 5000000"
                            oninput="recalculateExtraLimitPreview()"
                            onfocus="this.select()"
                            class="w-full px-3 py-2.5 text-sm border border-line rounded-lg bg-panel text-charcoal font-mono font-bold focus:outline-none focus:ring-1 focus:ring-forest"
                        >
                        <input type="hidden" name="extra_limit_amount" id="el_hidden_extra_amount" value="">
                        <input type="hidden" name="target_total_limit" id="el_hidden_target_total" value="">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="el_starts_at" class="block text-xs font-semibold text-charcoal mb-1">Mulai Berlaku (Opsional)</label>
                            <input type="date" name="starts_at" id="el_starts_at" class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest">
                            <span class="text-[10px] text-muted">Kosongkan untuk aktif hari ini</span>
                        </div>
                        <div>
                            <label for="el_expires_at" class="block text-xs font-semibold text-charcoal mb-1">Berakhir Tanggal (Opsional)</label>
                            <input type="date" name="expires_at" id="el_expires_at" class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest">
                            <span class="text-[10px] text-muted">Otomatis berakhir lewat tgl ini</span>
                        </div>
                    </div>

                    <div>
                        <label for="el_notes" class="block text-xs font-semibold text-charcoal mb-1">Catatan Extra Limit (Opsional)</label>
                        <input type="text" name="notes" id="el_notes" placeholder="Contoh: Extra limit liburan luar negeri" class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest">
                    </div>

                    <div class="p-3 rounded-xl border border-line bg-cream/30 text-xs space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-muted">Total Limit Efektif:</span>
                            <span id="elPreviewEffective" class="font-mono font-bold text-charcoal">Rp 0</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">Estimasi Sisa Limit Tersedia:</span>
                            <span id="elPreviewAvailable" class="font-mono font-bold text-forest">Rp 0</span>
                        </div>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-4 border-t border-line">
                        <button type="button" onclick="closeLimitManagerModal()" class="w-full sm:w-auto min-h-[44px] px-4 py-2 border border-line rounded-lg text-xs font-bold text-muted hover:text-charcoal bg-panel transition cursor-pointer">Batal</button>
                        <button type="submit" id="btnSubmitExtraLimit" class="w-full sm:w-auto min-h-[44px] px-5 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer">
                            Simpan Extra Limit
                        </button>
                    </div>
                </form>

                <form id="removeExtraLimitForm" method="POST" action="" class="hidden pt-2 border-t border-dashed border-line">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full min-h-[40px] px-4 py-2 rounded-lg border border-red/30 bg-red/10 text-red text-xs font-bold hover:bg-red hover:text-white transition cursor-pointer">
                        Nonaktifkan &amp; Hapus Extra Limit Saat Ini
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Bayar Tagihan Kartu Kredit -->
    <div id="payBillModal" role="dialog" aria-modal="true" aria-labelledby="payBillModalTitle" onclick="if (event.target === this) closePayBillModal()" class="hidden fixed inset-0 z-50 flex items-start sm:items-center justify-center p-3 sm:p-4 overflow-y-auto bg-charcoal/60">
        <div class="panel-card bg-panel w-full max-w-md rounded-2xl border border-line shadow-2xl p-4 sm:p-6 relative my-3 sm:my-0 max-h-[calc(100dvh-1.5rem)] sm:max-h-[90dvh] overflow-y-auto">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-line mb-4">
                <div class="min-w-0">
                    <h3 id="payBillModalTitle" class="font-serif text-lg text-charcoal font-medium">Bayar Tagihan Kartu Kredit</h3>
                    <p id="payBillModalSubtitle" class="text-xs text-muted">Pelunasan kewajiban / saldo hutang kartu</p>
                </div>
                <button type="button" onclick="closePayBillModal()" class="w-11 h-11 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-muted hover:text-charcoal hover:bg-cream cursor-pointer shrink-0" aria-label="Tutup modal">✕</button>
            </div>

            <form id="payBillForm" method="POST" action="" class="space-y-4">
                @csrf
                <div id="payBillInstallmentIdsContainer"></div>

                <div id="quickAmountOptions" class="p-2.5 rounded-lg border border-line bg-cream/30 space-y-1.5">
                    <span class="text-[10px] uppercase font-bold text-muted block">Pilihan Pembayaran:</span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button 
                            type="button" 
                            id="btnQuickStatement" 
                            onclick="selectQuickAmount('statement')" 
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-forest bg-forest/10 text-forest text-left transition cursor-pointer"
                        >
                            <span class="block text-[10px] text-muted font-normal">Tagihan Bulan Ini</span>
                            <span id="quickStatementAmountText" class="block font-mono">Rp 0</span>
                        </button>
                        <button 
                            type="button" 
                            id="btnQuickTotal" 
                            onclick="selectQuickAmount('total')" 
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-line bg-panel text-muted hover:text-charcoal text-left transition cursor-pointer"
                        >
                            <span class="block text-[10px] text-muted font-normal">Total Seluruh Kewajiban</span>
                            <span id="quickTotalAmountText" class="block font-mono">Rp 0</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="pay_bill_source_account_id" class="block text-xs font-semibold text-charcoal mb-1">
                        Rekening Kas / Bank Sumber Dana <span class="text-red">*</span>
                    </label>
                    <select 
                        name="source_account_id" 
                        id="pay_bill_source_account_id" 
                        required 
                        class="w-full px-3 py-2.5 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest cursor-pointer"
                    >
                        <option value="">-- Pilih Rekening Sumber --</option>
                        @foreach ($cashAccounts as $acc)
                            <option value="{{ $acc->id }}">
                                {{ $acc->name }} (Saldo: {{ $acc->formatted_balance }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="pay_bill_amount" class="block text-xs font-semibold text-charcoal mb-1">
                        Nominal Pembayaran Pokok Tagihan (Rp) <span class="text-red">*</span>
                    </label>
                    <input 
                        type="number" 
                        name="amount" 
                        id="pay_bill_amount" 
                        required 
                        min="0.01"
                        step="any"
                        placeholder="Contoh: 1500000"
                        oninput="recalculatePayBillLateInterest()"
                        onfocus="this.select()"
                        class="w-full px-3 py-2.5 text-xs border border-line rounded-lg bg-panel text-charcoal font-mono font-bold text-base focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                    <div id="payBillLiabilityHint" class="text-[10px] text-muted mt-1"></div>
                </div>

                <div>
                    <label for="pay_bill_payment_date" class="block text-xs font-semibold text-charcoal mb-1">
                        Tanggal Pembayaran <span class="text-red">*</span>
                    </label>
                    <input 
                        type="date" 
                        name="payment_date" 
                        id="pay_bill_payment_date" 
                        required 
                        onchange="recalculatePayBillLateInterest()"
                        value="{{ (app('currentSpace') ? app('currentSpace')->now() : now())->toDateString() }}"
                        class="w-full px-3 py-2.5 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                </div>

                @include('partials._late-interest-payment-box', [
                    'key' => 'payBill',
                    'boxId' => 'payBillLateInterestBox',
                    'noticeId' => 'payBillLateNotice',
                    'inputId' => 'pay_bill_late_interest_amount',
                    'waiveId' => 'pay_bill_waive_late',
                    'totalOutflowId' => 'payBillTotalOutflowText',
                    'title' => 'Denda / Bunga Keterlambatan',
                    'outflowLabel' => 'Total Keluar dari Rekening:',
                    'recalculateFn' => 'recalculatePayBillLateInterest',
                ])

                <div>
                    <label for="pay_bill_notes" class="block text-xs font-semibold text-charcoal mb-1">Catatan (Opsional)</label>
                    <input 
                        type="text" 
                        name="notes" 
                        id="pay_bill_notes" 
                        placeholder="Contoh: Pembayaran tagihan bulanan..."
                        class="w-full px-3 py-2 text-xs border border-line rounded-lg bg-panel text-charcoal focus:outline-none focus:ring-1 focus:ring-forest"
                    >
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-end gap-2 pt-4 border-t border-line">
                    <button 
                        type="button" 
                        onclick="closePayBillModal()" 
                        class="w-full sm:w-auto min-h-[44px] px-4 py-2 border border-line rounded-lg text-xs font-bold text-muted hover:text-charcoal bg-panel transition cursor-pointer"
                    >
                        Batal
                    </button>
                    <button 
                        type="submit" 
                        id="btnSubmitPayBill"
                        class="w-full sm:w-auto min-h-[44px] px-5 py-2 border border-forest/30 bg-forest text-white rounded-lg text-xs font-bold hover:bg-forest-hover transition cursor-pointer flex items-center justify-center gap-2 shadow-xs"
                    >
                        <span id="btnSubmitPayBillText">Konfirmasi Bayar Tagihan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    @include('partials._edit-plan-name-modal')
    @include('partials._late-interest-js')
    <script>
        let currentModalStatementAmount = 0;
        let currentModalTotalLiability = 0;
        let currentModalPendingIds = [];
        let currentModalLateConfig = { type: 'none', rate: 0, graceDays: 0, installments: [] };
        let currentModalPayMode = 'statement';

        window.ArusLateInterest.registerPanel('payBill', {
            boxId: 'payBillLateInterestBox',
            toggleWrapId: 'payBillLateToggleWrap',
            toggleBtnId: 'payBillLateToggleBtn',
            closeBtnId: 'payBillLateCloseBtn',
            noticeId: 'payBillLateNotice',
            inputId: 'pay_bill_late_interest_amount',
            waiveId: 'pay_bill_waive_late',
            totalOutflowId: 'payBillTotalOutflowText',
            getBaseAmount: () => Number(document.getElementById('pay_bill_amount')?.value) || 0,
        });

        function openPayBillModal(id, name, statementAmount, formattedStatementAmount, totalLiability, formattedTotalLiability, pendingIds = [], lateType = 'none', lateRate = 0, lateGraceDays = 0, pendingInstallments = []) {
            document.getElementById('payBillModalTitle').textContent = 'Bayar Tagihan ' + name;
            document.getElementById('payBillForm').action = "/credit/accounts/" + id + "/pay-bill";

            currentModalStatementAmount = Number(statementAmount) || 0;
            currentModalTotalLiability = Number(totalLiability) || 0;
            currentModalPendingIds = Array.isArray(pendingIds) ? pendingIds : [];
            currentModalLateConfig = {
                type: lateType || 'none',
                rate: Number(lateRate) || 0,
                graceDays: parseInt(lateGraceDays, 10) || 0,
                installments: Array.isArray(pendingInstallments) ? pendingInstallments : [],
            };

            window.ArusLateInterest.resetPanel('payBill');

            document.getElementById('quickStatementAmountText').textContent = formattedStatementAmount || 'Rp 0';
            document.getElementById('quickTotalAmountText').textContent = formattedTotalLiability || 'Rp 0';

            if (currentModalStatementAmount > 0) {
                selectQuickAmount('statement');
            } else {
                selectQuickAmount('total');
            }

            document.getElementById('payBillLiabilityHint').textContent = 'Kewajiban aktif total: ' + formattedTotalLiability;
            document.getElementById('payBillModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('pay_bill_source_account_id').focus(), 50);
        }

        function selectQuickAmount(type) {
            currentModalPayMode = type;
            const btnStatement = document.getElementById('btnQuickStatement');
            const btnTotal = document.getElementById('btnQuickTotal');
            const inputAmount = document.getElementById('pay_bill_amount');
            const container = document.getElementById('payBillInstallmentIdsContainer');
            container.innerHTML = '';

            if (type === 'statement') {
                btnStatement.className = 'px-2.5 py-1.5 rounded-lg text-xs font-bold border border-forest bg-forest/10 text-forest text-left transition cursor-pointer';
                btnTotal.className = 'px-2.5 py-1.5 rounded-lg text-xs font-bold border border-line bg-panel text-muted hover:text-charcoal text-left transition cursor-pointer';
                inputAmount.value = currentModalStatementAmount;

                currentModalPendingIds.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'installment_ids[]';
                    input.value = id;
                    container.appendChild(input);
                });
            } else {
                btnTotal.className = 'px-2.5 py-1.5 rounded-lg text-xs font-bold border border-forest bg-forest/10 text-forest text-left transition cursor-pointer';
                btnStatement.className = 'px-2.5 py-1.5 rounded-lg text-xs font-bold border border-line bg-panel text-muted hover:text-charcoal text-left transition cursor-pointer';
                inputAmount.value = currentModalTotalLiability;
            }

            recalculatePayBillLateInterest();
        }

        function recalculatePayBillLateInterest() {
            const payDate = document.getElementById('pay_bill_payment_date')?.value || '';
            const amount = Number(document.getElementById('pay_bill_amount')?.value) || 0;

            const items = currentModalPayMode === 'statement' && currentModalPendingIds.length > 0
                ? currentModalLateConfig.installments.filter(i => currentModalPendingIds.includes(i.id))
                : currentModalLateConfig.installments;

            let remaining = amount;
            const calc = window.ArusLateInterest.calculateForItems(
                items,
                payDate,
                currentModalLateConfig.type,
                currentModalLateConfig.rate,
                currentModalLateConfig.graceDays,
                (inst) => {
                    const instPrincipal = Number(inst.principal_amount) || 0;
                    if (currentModalPayMode === 'statement') {
                        return instPrincipal;
                    }
                    const instContractual = Number(inst.contractual_total || instPrincipal);
                    if (remaining + 0.001 >= instContractual) {
                        remaining -= instContractual;
                        return instPrincipal;
                    }
                    remaining = 0;
                    return 0;
                }
            );

            let notice = '';
            if (calc.total > 0) {
                notice = currentModalLateConfig.type === 'fixed_amount'
                    ? calc.overdueCount + ' item tagihan melewati jatuh tempo. Denda tetap otomatis: ' + window.ArusLateInterest.formatCurrency(calc.total) + '.'
                    : calc.overdueCount + ' item tagihan melewati jatuh tempo pada tanggal bayar ini. Estimasi bunga otomatis: ' + window.ArusLateInterest.formatCurrency(calc.total) + '.';
            } else if (calc.anyInGrace && currentModalLateConfig.type !== 'none') {
                notice = 'Terlambat ' + calc.maxDaysOverdue + ' hari (masih dalam masa tenggang ' + currentModalLateConfig.graceDays + ' hari).';
            }

            window.ArusLateInterest.syncPanel('payBill', {
                autoTotal: calc.total,
                autoNotice: notice,
            });
        }

        function closePayBillModal() {
            document.getElementById('payBillModal').classList.add('hidden');
        }

        function onLoanLimitOptionChange() {
            const type = document.getElementById('credit_account_type')?.value || 'credit_card';
            toggleCreditAccountTypeFields(type);
        }

        function loanUsesLimit() {
            const type = document.getElementById('credit_account_type')?.value || 'credit_card';
            if (type !== 'loan') {
                return true;
            }
            return Boolean(document.getElementById('loan_has_limit_1')?.checked);
        }

        function toggleCreditAccountTypeFields(type) {
            const isLoan = type === 'loan';
            const loanOptionBox = document.getElementById('loanLimitOptionBox');
            const hasLimitYes = document.getElementById('loan_has_limit_1');
            const hasLimitNo = document.getElementById('loan_has_limit_0');
            const limitSection = document.getElementById('creditLimitConfigSection');
            const loanNotice = document.getElementById('loanNoLimitNotice');
            const limitInput = document.getElementById('credit_account_limit');
            const facilitySelect = document.getElementById('credit_account_facility_id');

            if (loanOptionBox) {
                loanOptionBox.classList.toggle('hidden', !isLoan);
            }
            if (hasLimitYes && hasLimitNo) {
                hasLimitYes.disabled = !isLoan;
                hasLimitNo.disabled = !isLoan;
                if (isLoan && !hasLimitYes.checked && !hasLimitNo.checked) {
                    hasLimitNo.checked = true;
                }
            }

            const isNonLimitLoan = isLoan && !loanUsesLimit();

            if (isNonLimitLoan) {
                limitSection?.classList.add('hidden');
                loanNotice?.classList.remove('hidden');
                limitInput?.removeAttribute('required');
                facilitySelect?.removeAttribute('required');
            } else {
                limitSection?.classList.remove('hidden');
                loanNotice?.classList.add('hidden');
                const mode = document.getElementById('limit_mode_facility')?.checked ? 'facility' : 'standalone';
                toggleLimitMode(mode);
            }
        }

        function toggleLimitMode(mode) {
            const usesLimit = loanUsesLimit();
            const standaloneBox = document.getElementById('standalone_limit_container');
            const facilityBox = document.getElementById('facility_limit_container');
            const limitInput = document.getElementById('credit_account_limit');
            const facilitySelect = document.getElementById('credit_account_facility_id');

            if (mode === 'facility') {
                standaloneBox.classList.add('hidden');
                facilityBox.classList.remove('hidden');
                limitInput.removeAttribute('required');
                if (usesLimit) {
                    facilitySelect.setAttribute('required', 'required');
                }
            } else {
                facilityBox.classList.add('hidden');
                standaloneBox.classList.remove('hidden');
                if (usesLimit) {
                    limitInput.setAttribute('required', 'required');
                }
                facilitySelect.removeAttribute('required');
                facilitySelect.value = '';
                document.getElementById('credit_account_sub_limit').value = '';
            }
        }

        function openCreditAccountModal() {
            document.getElementById('modalTitle').textContent = 'Tambah Akun Kredit';
            document.getElementById('creditAccountForm').action = "{{ route('credit.accounts.store') }}";
            document.getElementById('formMethod').value = 'POST';
            document.getElementById('credit_account_name').value = '';
            document.getElementById('credit_account_type').value = 'credit_card';
            const defaultHasLimitNo = document.getElementById('loan_has_limit_0');
            const defaultHasLimitYes = document.getElementById('loan_has_limit_1');
            if (defaultHasLimitNo && defaultHasLimitYes) {
                defaultHasLimitNo.checked = true;
                defaultHasLimitYes.checked = false;
            }
            document.getElementById('limit_mode_standalone').checked = true;
            toggleLimitMode('standalone');
            toggleCreditAccountTypeFields('credit_card');
            document.getElementById('credit_account_limit').value = '';
            document.getElementById('credit_account_facility_id').value = '';
            document.getElementById('credit_account_sub_limit').value = '';
            document.getElementById('credit_account_temporary_limit').value = '';
            document.getElementById('credit_account_temporary_limit_expires_at').value = '';
            document.getElementById('credit_account_billing_cycle').value = '';
            document.getElementById('credit_account_due_day').value = '';
            document.getElementById('credit_account_late_interest_type').value = 'none';
            document.getElementById('credit_account_late_interest_rate').value = '';
            document.getElementById('credit_account_late_interest_grace').value = '0';
            window.onLateInterestTypeChange('credit_account_late_interest');
            document.getElementById('btnSaveCreditAccountText').textContent = 'Simpan Akun Kredit';
            document.getElementById('creditAccountModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('credit_account_name').focus(), 50);
        }

        function openEditCreditAccountModal(account) {
            document.getElementById('modalTitle').textContent = 'Edit Akun Kredit';
            document.getElementById('creditAccountForm').action = "/credit/accounts/" + account.id;
            document.getElementById('formMethod').value = 'PUT';
            document.getElementById('credit_account_name').value = account.name;
            document.getElementById('credit_account_type').value = account.type;
            const editHasLimitYes = document.getElementById('loan_has_limit_1');
            const editHasLimitNo = document.getElementById('loan_has_limit_0');
            if (editHasLimitYes && editHasLimitNo) {
                const accountHasLimit = Boolean(account.has_limit) || Number(account.credit_limit || 0) > 0 || Boolean(account.credit_facility_id);
                editHasLimitYes.checked = account.type === 'loan' && accountHasLimit;
                editHasLimitNo.checked = account.type !== 'loan' || !accountHasLimit;
            }

            if (account.credit_facility_id) {
                document.getElementById('limit_mode_facility').checked = true;
                toggleLimitMode('facility');
                document.getElementById('credit_account_facility_id').value = account.credit_facility_id;
                document.getElementById('credit_account_sub_limit').value = account.sub_limit || '';
                document.getElementById('credit_account_limit').value = account.credit_limit || '';
            } else {
                document.getElementById('limit_mode_standalone').checked = true;
                toggleLimitMode('standalone');
                document.getElementById('credit_account_limit').value = account.credit_limit;
                document.getElementById('credit_account_facility_id').value = '';
                document.getElementById('credit_account_sub_limit').value = '';
            }

            document.getElementById('credit_account_temporary_limit').value = Number(account.temporary_limit || 0) > 0
                ? account.temporary_limit
                : '';
            document.getElementById('credit_account_temporary_limit_expires_at').value = account.temporary_limit_expires_at
                ? String(account.temporary_limit_expires_at).substring(0, 10)
                : '';
            toggleCreditAccountTypeFields(account.type);
            document.getElementById('credit_account_billing_cycle').value = account.billing_cycle_day || '';
            document.getElementById('credit_account_due_day').value = account.due_day || '';
            document.getElementById('credit_account_late_interest_type').value = account.late_interest_type || 'none';
            const rateNum = Number(account.late_interest_rate || 0);
            document.getElementById('credit_account_late_interest_rate').value = rateNum > 0
                ? String(rateNum).replace('.', ',')
                : '';
            document.getElementById('credit_account_late_interest_grace').value = account.late_grace_days ?? 0;
            window.onLateInterestTypeChange('credit_account_late_interest');
            document.getElementById('btnSaveCreditAccountText').textContent = 'Perbarui Akun Kredit';
            document.getElementById('creditAccountModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('credit_account_name').focus(), 50);
        }

        function closeCreditAccountModal() {
            document.getElementById('creditAccountModal').classList.add('hidden');
        }

        function openCreditFacilityModal() {
            document.getElementById('facilityModalTitle').textContent = 'Tambah Fasilitas Limit Gabungan';
            document.getElementById('creditFacilityForm').action = "{{ route('credit.facilities.store') }}";
            document.getElementById('facilityFormMethod').value = 'POST';
            document.getElementById('credit_facility_name').value = '';
            document.getElementById('credit_facility_limit').value = '';
            document.getElementById('credit_facility_notes').value = '';
            document.getElementById('btnSaveCreditFacilityText').textContent = 'Simpan Fasilitas';
            document.getElementById('creditFacilityModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('credit_facility_name').focus(), 50);
        }

        function openEditCreditFacilityModal(facility) {
            document.getElementById('facilityModalTitle').textContent = 'Edit Fasilitas Limit Gabungan';
            document.getElementById('creditFacilityForm').action = "/credit/facilities/" + facility.id;
            document.getElementById('facilityFormMethod').value = 'PUT';
            document.getElementById('credit_facility_name').value = facility.name;
            document.getElementById('credit_facility_limit').value = facility.total_limit;
            document.getElementById('credit_facility_notes').value = facility.notes || '';
            document.getElementById('btnSaveCreditFacilityText').textContent = 'Perbarui Fasilitas';
            document.getElementById('creditFacilityModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('credit_facility_name').focus(), 50);
        }

        function closeCreditFacilityModal() {
            document.getElementById('creditFacilityModal').classList.add('hidden');
        }

        document.getElementById('creditFacilityForm')?.addEventListener('submit', function() {
            const btn = document.getElementById('btnSaveCreditFacility');
            const txt = document.getElementById('btnSaveCreditFacilityText');
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            txt.innerHTML = '<span class="inline-block animate-spin mr-1">⏳</span> Menyimpan...';
        });

        document.getElementById('creditAccountForm').addEventListener('submit', function() {
            const btn = document.getElementById('btnSaveCreditAccount');
            const txt = document.getElementById('btnSaveCreditAccountText');
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            txt.innerHTML = '<span class="inline-block animate-spin mr-1">⏳</span> Menyimpan...';
        });

        document.getElementById('payBillForm')?.addEventListener('submit', function() {
            const btn = document.getElementById('btnSubmitPayBill');
            const txt = document.getElementById('btnSubmitPayBillText');
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            txt.innerHTML = '<span class="inline-block animate-spin mr-1">⏳</span> Memproses Pembayaran...';
        });

        let limitManagerState = null;

        function openLimitManagerModal(state) {
            limitManagerState = state;
            const prefix = state.kind === 'facility'
                ? '/credit/facilities/' + state.id
                : '/credit/accounts/' + state.id;

            document.getElementById('limitManagerModalTitle').textContent = 'Kelola Limit: ' + state.name;
            document.getElementById('limitManagerSubtitle').textContent = state.kind === 'facility'
                ? 'Fasilitas Limit Gabungan (Pool Bersama)'
                : (state.isSharedNoSub ? 'Menggunakan Plafon Bersama (' + state.facilityName + ')' : 'Atur New Limit permanen atau Extra Limit sementara');

            document.getElementById('lmCurrentPermanent').textContent = window.ArusLateInterest.formatCurrency(state.permanentLimit);
            document.getElementById('lmCurrentExtra').textContent = state.temporaryLimit > 0
                ? '+' + window.ArusLateInterest.formatCurrency(state.temporaryLimit)
                : 'Rp 0';
            document.getElementById('lmCurrentLiability').textContent = window.ArusLateInterest.formatCurrency(state.currentLiability);

            document.getElementById('newLimitForm').action = prefix + '/new-limit';
            document.getElementById('extraLimitForm').action = prefix + '/extra-limit';
            document.getElementById('removeExtraLimitForm').action = prefix + '/extra-limit';

            const sharedNotice = document.getElementById('nlSharedNotice');
            if (state.isSharedNoSub) {
                sharedNotice.classList.remove('hidden');
                document.getElementById('nlSharedFacilityName').textContent = state.facilityName;
            } else {
                sharedNotice.classList.add('hidden');
            }

            const resetWrap = document.getElementById('nlResetExtraWrapper');
            const resetChk = document.getElementById('nl_reset_extra_limit');
            if (state.temporaryLimit > 0 && !state.isSharedNoSub) {
                resetWrap.classList.remove('hidden');
                resetWrap.classList.add('flex');
                document.getElementById('nlResetExtraAmt').textContent = Number(state.temporaryLimit).toLocaleString('id-ID');
                resetChk.checked = false;
            } else {
                resetWrap.classList.add('hidden');
                resetWrap.classList.remove('flex');
                resetChk.checked = false;
            }

            const removeExtraForm = document.getElementById('removeExtraLimitForm');
            if (state.temporaryLimit > 0) {
                removeExtraForm.classList.remove('hidden');
            } else {
                removeExtraForm.classList.add('hidden');
            }

            document.getElementById('nl_notes').value = '';
            document.getElementById('el_starts_at').value = state.startsAt || '';
            document.getElementById('el_expires_at').value = state.expiresAt || '';
            document.getElementById('el_notes').value = state.tempNotes || '';

            setNewLimitAction('upgrade');
            setNewLimitInputMode('target');
            document.getElementById('nl_amount_input').value = state.permanentLimit > 0 ? state.permanentLimit : '';
            recalculateNewLimitPreview();

            setExtraLimitInputMode('delta');
            document.getElementById('el_amount_input').value = state.temporaryLimit > 0 ? state.temporaryLimit : '';
            recalculateExtraLimitPreview();

            switchLimitManagerTab('new');
            document.getElementById('limitManagerModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('nl_amount_input').focus(), 50);
        }

        function closeLimitManagerModal() {
            document.getElementById('limitManagerModal').classList.add('hidden');
        }

        function switchLimitManagerTab(tab) {
            const newForm = document.getElementById('newLimitForm');
            const extraSec = document.getElementById('extraLimitSection');
            const btnNew = document.getElementById('lmTabNewBtn');
            const btnExtra = document.getElementById('lmTabExtraBtn');

            if (tab === 'extra') {
                newForm.classList.add('hidden');
                extraSec.classList.remove('hidden');
                btnExtra.className = 'py-2 px-3 rounded-lg bg-forest text-white transition cursor-pointer';
                btnNew.className = 'py-2 px-3 rounded-lg text-muted hover:text-charcoal transition cursor-pointer';
            } else {
                extraSec.classList.add('hidden');
                newForm.classList.remove('hidden');
                btnNew.className = 'py-2 px-3 rounded-lg bg-forest text-white transition cursor-pointer';
                btnExtra.className = 'py-2 px-3 rounded-lg text-muted hover:text-charcoal transition cursor-pointer';
            }
        }

        function setNewLimitAction(action) {
            document.getElementById('nl_action_type').value = action;
            const btnUp = document.getElementById('nlBtnUpgrade');
            const btnDown = document.getElementById('nlBtnDowngrade');

            if (action === 'downgrade') {
                btnDown.className = 'p-2.5 rounded-lg border border-amber-500 bg-amber-500/10 text-amber-700 dark:text-amber-300 font-bold transition cursor-pointer text-left';
                btnUp.className = 'p-2.5 rounded-lg border border-line bg-panel text-charcoal font-bold transition cursor-pointer text-left';
            } else {
                btnUp.className = 'p-2.5 rounded-lg border border-forest bg-forest/10 text-forest font-bold transition cursor-pointer text-left';
                btnDown.className = 'p-2.5 rounded-lg border border-line bg-panel text-charcoal font-bold transition cursor-pointer text-left';
            }

            setNewLimitInputMode(document.getElementById('nl_input_mode').value);
            recalculateNewLimitPreview();
        }

        function setNewLimitInputMode(mode) {
            document.getElementById('nl_input_mode').value = mode;
            const action = document.getElementById('nl_action_type').value;
            const btnTarget = document.getElementById('nlModeTargetBtn');
            const btnDelta = document.getElementById('nlModeDeltaBtn');
            const label = document.getElementById('nlAmountLabel');

            if (mode === 'delta') {
                btnDelta.className = 'px-2 py-0.5 bg-forest text-white cursor-pointer';
                btnTarget.className = 'px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer';
                label.innerHTML = (action === 'downgrade' ? 'Nominal Penurunan Limit (-Rp)' : 'Nominal Kenaikan Limit (+Rp)') + ' <span class="text-red">*</span>';
            } else {
                btnTarget.className = 'px-2 py-0.5 bg-forest text-white cursor-pointer';
                btnDelta.className = 'px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer';
                label.innerHTML = 'Target Limit Baru Permanen (Rp) <span class="text-red">*</span>';
            }
            recalculateNewLimitPreview();
        }

        function recalculateNewLimitPreview() {
            if (!limitManagerState) return;
            const action = document.getElementById('nl_action_type').value;
            const mode = document.getElementById('nl_input_mode').value;
            const rawVal = Number(document.getElementById('nl_amount_input')?.value) || 0;
            const currentPerm = limitManagerState.permanentLimit;
            const resetExtra = document.getElementById('nl_reset_extra_limit')?.checked;
            const activeExtra = (!resetExtra && limitManagerState.hasActiveTemp && !limitManagerState.isSharedNoSub)
                ? limitManagerState.temporaryLimit
                : 0;

            let computedNew = currentPerm;
            if (mode === 'delta') {
                computedNew = action === 'downgrade'
                    ? Math.max(0, currentPerm - rawVal)
                    : currentPerm + rawVal;
                document.getElementById('nl_hidden_adjustment_amount').value = rawVal;
                document.getElementById('nl_hidden_new_limit').value = '';
            } else {
                computedNew = Math.max(0, rawVal);
                document.getElementById('nl_hidden_new_limit').value = computedNew;
                document.getElementById('nl_hidden_adjustment_amount').value = '';
            }

            const delta = Math.round((computedNew - currentPerm) * 100) / 100;
            const effectiveNew = computedNew + activeExtra;
            const estAvailable = Math.max(0, effectiveNew - limitManagerState.currentLiability);

            document.getElementById('nlPreviewTransition').textContent =
                window.ArusLateInterest.formatCurrency(currentPerm) + ' → ' + window.ArusLateInterest.formatCurrency(computedNew);

            const deltaEl = document.getElementById('nlPreviewDelta');
            deltaEl.textContent = (delta >= 0 ? '+' : '-') + window.ArusLateInterest.formatCurrency(Math.abs(delta));
            deltaEl.className = 'font-mono font-bold ' + (delta >= 0 ? 'text-forest' : 'text-red');

            document.getElementById('nlPreviewAvailable').textContent = window.ArusLateInterest.formatCurrency(estAvailable);

            const overWarn = document.getElementById('nlOverLimitWarning');
            if (effectiveNew < limitManagerState.currentLiability) {
                overWarn.classList.remove('hidden');
            } else {
                overWarn.classList.add('hidden');
            }
        }

        function setExtraLimitInputMode(mode) {
            document.getElementById('el_input_mode').value = mode;
            const btnDelta = document.getElementById('elModeDeltaBtn');
            const btnTotal = document.getElementById('elModeTotalBtn');
            const label = document.getElementById('elAmountLabel');

            if (mode === 'total') {
                btnTotal.className = 'px-2 py-0.5 bg-forest text-white cursor-pointer';
                btnDelta.className = 'px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer';
                label.innerHTML = 'Target Total Limit Sementara (Rp) <span class="text-red">*</span>';
            } else {
                btnDelta.className = 'px-2 py-0.5 bg-forest text-white cursor-pointer';
                btnTotal.className = 'px-2 py-0.5 bg-panel text-muted hover:text-charcoal cursor-pointer';
                label.innerHTML = 'Tambahan Extra Limit (+Rp) <span class="text-red">*</span>';
            }
            recalculateExtraLimitPreview();
        }

        function recalculateExtraLimitPreview() {
            if (!limitManagerState) return;
            const mode = document.getElementById('el_input_mode').value;
            const rawVal = Number(document.getElementById('el_amount_input')?.value) || 0;
            const perm = limitManagerState.permanentLimit;

            let extraAmt = 0;
            if (mode === 'total') {
                extraAmt = Math.max(0, rawVal - perm);
                document.getElementById('el_hidden_target_total').value = rawVal;
                document.getElementById('el_hidden_extra_amount').value = '';
            } else {
                extraAmt = Math.max(0, rawVal);
                document.getElementById('el_hidden_extra_amount').value = extraAmt;
                document.getElementById('el_hidden_target_total').value = '';
            }

            const effective = perm + extraAmt;
            const avail = Math.max(0, effective - limitManagerState.currentLiability);
            document.getElementById('elPreviewEffective').textContent = window.ArusLateInterest.formatCurrency(effective);
            document.getElementById('elPreviewAvailable').textContent = window.ArusLateInterest.formatCurrency(avail);
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                if (!document.getElementById('limitManagerModal')?.classList.contains('hidden')) {
                    closeLimitManagerModal();
                }
                if (!document.getElementById('creditAccountModal').classList.contains('hidden')) {
                    closeCreditAccountModal();
                }
                if (!document.getElementById('creditFacilityModal').classList.contains('hidden')) {
                    closeCreditFacilityModal();
                }
                if (!document.getElementById('payBillModal').classList.contains('hidden')) {
                    closePayBillModal();
                }
            }
        });
    </script>
</x-layouts.app>
