@props([
    'title' => null,
    'description' => null,
])
@php
    $metaDescription = $description ?? 'ARUS Keuangan adalah aplikasi manajemen keuangan pribadi dan bersama untuk mencatat transaksi, anggaran, tagihan, cicilan, dan proyeksi arus kas.';
    $isSettingsActive = request()->routeIs(
        'categories.*',
        'transaction-rules.*',
        'members.*',
        'currencies.*',
        'spaces.*',
        'activity-logs.*',
        'profile.*'
    );
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Dashboard' }} - ARUS Keuangan</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('arus-logo.svg') }}">

    <script>
        (function() {
            try {
                var theme = localStorage.getItem('arus-theme') || 'system';
                var isDark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (isDark) {
                    document.documentElement.classList.add('dark');
                    document.documentElement.setAttribute('data-theme', 'dark');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.documentElement.setAttribute('data-theme', 'light');
                }
            } catch (e) {}
        })();
    </script>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full flex flex-col bg-ivory text-charcoal antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2.5 focus:rounded-lg focus:bg-forest focus:text-white focus:text-xs focus:font-bold focus:shadow-lg">
        Langsung ke konten utama
    </a>
    <div id="sidebarBackdrop" class="fixed inset-0 bg-charcoal/50 dark:bg-black/70 z-40 hidden lg:hidden" onclick="toggleSidebar()"></div>

    <div class="flex flex-1 min-h-screen">
        <aside id="appSidebar" class="fixed inset-y-0 left-0 z-50 w-64 max-w-[85vw] bg-sidebar border-r border-line flex flex-col py-4 px-3.5 overflow-y-auto overscroll-contain transform -translate-x-full transition-transform duration-200 ease-in-out lg:translate-x-0 lg:sticky lg:inset-auto lg:top-0 lg:h-screen lg:flex-shrink-0" aria-label="Navigasi Utama">
            <div class="flex items-center gap-2.5 px-1 pb-3.5 border-b border-line flex-shrink-0">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 min-w-0 flex-1 group">
                    <img src="{{ asset('arus-logo.svg') }}" alt="" width="36" height="36" class="arus-logo">
                    <div class="min-w-0 flex-1">
                        <span class="font-serif text-[21px] text-forest tracking-tight block leading-none">ARUS</span>
                        <span class="block text-[10.5px] font-medium text-muted mt-0.5 leading-tight">Buku Kas &amp; Arus</span>
                    </div>
                </a>
                <button type="button" class="lg:hidden ml-auto w-11 h-11 inline-flex items-center justify-center rounded-lg text-muted hover:text-charcoal hover:bg-cream transition-colors shrink-0 cursor-pointer" onclick="toggleSidebar()" aria-label="Tutup navigasi">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="mt-3.5 flex-shrink-0" id="workspaceDropdownContainer">
                <div class="text-[10.5px] font-semibold tracking-wider text-muted uppercase px-1 mb-1.5">Ruang Aktif</div>
                <div class="relative">
                    <button type="button" id="workspaceDropdownToggle" aria-expanded="false" aria-controls="workspaceDropdown" onclick="toggleDropdown('workspaceDropdown')" class="w-full workspace-card text-left cursor-pointer min-h-[44px] lg:min-h-[42px]">
                        <span class="avatar-circle w-7 h-7 text-[11px]">
                            {{ strtoupper(substr($currentSpace?->name ?? 'A', 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <span class="block truncate text-xs font-bold text-charcoal leading-tight">{{ $currentSpace?->name }}</span>
                            <span class="block text-[11px] text-muted font-normal leading-tight mt-0.5">
                                {{ $currentSpace?->isPersonal() ? 'Ruang Personal' : 'Ruang Bersama' }}
                            </span>
                        </div>
                        <svg class="w-4 h-4 text-muted ml-auto shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 15 12 18.75 15.75 15m-7.5-6L12 5.25 15.75 9" />
                        </svg>
                    </button>

                    <div id="workspaceDropdown" class="hidden absolute left-0 right-0 mt-1.5 rounded-lg shadow-lg bg-panel border border-line z-30 py-1.5">
                        <div class="px-3 py-1 text-[10.5px] font-bold text-muted uppercase tracking-wider">
                            Ganti Ruang Aktif
                        </div>
                        <div class="max-h-48 overflow-y-auto py-1">
                            @foreach ($userSpaces ?? [] as $spaceItem)
                                <form method="POST" action="{{ route('spaces.switch', $spaceItem) }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left px-3 min-h-[44px] lg:min-h-0 py-2 lg:py-1.5 text-xs flex items-center justify-between hover:bg-forest-light transition cursor-pointer {{ (int)$currentSpace?->id === (int)$spaceItem->id ? 'bg-forest-light font-bold text-forest' : 'text-charcoal' }}">
                                        <span class="truncate max-w-[130px]">{{ $spaceItem->name }}</span>
                                        <span class="text-[10px] px-1.5 py-0.5 rounded shrink-0 {{ $spaceItem->isPersonal() ? 'bg-cream text-charcoal' : 'bg-forest-light text-forest' }}">
                                            {{ $spaceItem->isPersonal() ? 'Personal' : 'Bersama' }}
                                        </span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                        <div class="border-t border-line pt-1 mt-1 px-1.5 space-y-0.5">
                            <a href="{{ route('spaces.create') }}" class="block px-2.5 py-1.5 text-xs text-forest hover:bg-forest-light rounded font-semibold">
                                + Buat Ruang Bersama
                            </a>
                            <a href="{{ route('spaces.index') }}" class="block px-2.5 py-1.5 text-xs text-muted hover:text-charcoal hover:bg-cream rounded">
                                Kelola Semua Ruang
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <nav class="flex-1 mt-4 space-y-3" aria-label="Navigasi utama">
                <div class="sidebar-nav-group" role="group" aria-labelledby="nav-group-overview">
                    <div id="nav-group-overview" class="nav-section-label">Ringkasan</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('dashboard') }}" class="sidebar-nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                            </svg>
                            <span>Dashboard</span>
                        </a>
                        <a href="{{ route('reports.index') }}" class="sidebar-nav-item {{ request()->routeIs('reports.index') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                            </svg>
                            <span>Laporan Keuangan</span>
                        </a>
                        <a href="{{ route('reports.net-worth') }}" class="sidebar-nav-item {{ request()->routeIs('reports.net-worth*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z" />
                            </svg>
                            <span>Kekayaan Bersih</span>
                        </a>
                    </div>
                </div>

                <div class="sidebar-nav-group" role="group" aria-labelledby="nav-group-cashflow">
                    <div id="nav-group-cashflow" class="nav-section-label">Arus Kas &amp; Akun</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('transactions.index') }}" class="sidebar-nav-item {{ request()->routeIs('transactions.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 17.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                            </svg>
                            <span>Transaksi</span>
                        </a>
                        <a href="{{ route('accounts.index') }}" class="sidebar-nav-item {{ request()->routeIs('accounts.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-6.75 3h18a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" />
                            </svg>
                            <span>Rekening &amp; Wallet</span>
                        </a>
                        <a href="{{ route('budgets.index') }}" class="sidebar-nav-item {{ request()->routeIs('budgets.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            <span>Anggaran</span>
                        </a>
                        <a href="{{ route('goals.index') }}" class="sidebar-nav-item {{ request()->routeIs('goals.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.504-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.003 0H9.497m5.003 0a3 3 0 0 0 2.997-3.188l-.34-4.425a3 3 0 0 0-2.993-2.762H8.836a3 3 0 0 0-2.993 2.762l-.34 4.425A3 3 0 0 0 8.497 14.25" />
                            </svg>
                            <span>Target &amp; Bersama</span>
                        </a>
                        <a href="{{ route('short-plans.index') }}" class="sidebar-nav-item {{ request()->routeIs('short-plans.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />
                            </svg>
                            <span>Short Plan</span>
                        </a>
                    </div>
                </div>

                <div class="sidebar-nav-group" role="group" aria-labelledby="nav-group-planning">
                    <div id="nav-group-planning" class="nav-section-label">Kredit &amp; Perencanaan</div>
                    <div class="space-y-0.5">
                        <a href="{{ route('credit.index') }}" class="sidebar-nav-item {{ request()->routeIs('credit.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                            </svg>
                            <span>Kredit &amp; Cicilan</span>
                        </a>
                        <a href="{{ route('receivables.index') }}" class="sidebar-nav-item {{ request()->routeIs('receivables.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                            </svg>
                            <span>Piutang &amp; Talangan</span>
                        </a>
                        <a href="{{ route('recurring.index') }}" class="sidebar-nav-item {{ request()->routeIs('recurring.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <span>Jadwal Berulang</span>
                        </a>
                        <a href="{{ route('projections.index') }}" class="sidebar-nav-item {{ request()->routeIs('projections.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941" />
                            </svg>
                            <span>Proyeksi Arus Kas</span>
                        </a>
                        <a href="{{ route('simulations.index') }}" class="sidebar-nav-item {{ request()->routeIs('simulations.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 15.75V18m-7.5-6.75h.008v.008H8.25v-.008Zm0 2.25h.008v.008H8.25V13.5Zm0 2.25h.008v.008H8.25v-.008Zm0 2.25h.008v.008H8.25V18Zm2.498-6.75h.007v.008h-.007v-.008Zm0 2.25h.007v.008h-.007V13.5Zm0 2.25h.007v.008h-.007v-.008Zm0 2.25h.007v.008h-.007V18Zm2.504-6.75h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V13.5Zm0 2.25h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V18m2.498-12.75H6.75A2.25 2.25 0 0 0 4.5 7.5v12a2.25 2.25 0 0 0 2.25 2.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-12a2.25 2.25 0 0 0-2.25-2.25Zm0 0V4.5a2.25 2.25 0 0 0-2.25-2.25h-6A2.25 2.25 0 0 0 6.75 4.5v.75" />
                            </svg>
                            <span>Simulasi Keputusan</span>
                        </a>
                        <a href="{{ route('reminders.index') }}" class="sidebar-nav-item {{ request()->routeIs('reminders.*') ? 'active' : '' }}">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                            </svg>
                            <span>Pengingat</span>
                        </a>
                    </div>
                </div>

                <div class="sidebar-nav-group" role="group" aria-labelledby="nav-group-settings">
                    <details class="sidebar-nav-details" @if ($isSettingsActive) open @endif>
                        <summary id="nav-group-settings" class="sidebar-nav-toggle nav-section-label w-full flex items-center justify-between cursor-pointer select-none min-h-[36px] lg:min-h-[28px] rounded-md hover:text-charcoal focus-visible:outline-2 focus-visible:outline-forest">
                            <span>Pengaturan &amp; Data</span>
                            <svg class="sidebar-chevron w-3.5 h-3.5 text-muted transition-transform duration-150 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </summary>
                        <div class="space-y-0.5 mt-1">
                            <a href="{{ route('categories.index') }}" class="sidebar-nav-item {{ request()->routeIs('categories.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.386l5.228-3.076c.827-.486 1.164-1.503.744-2.316L17.72 6.84a2.25 2.25 0 0 0-1.591-.659H11.5" />
                                </svg>
                                <span>Kategori</span>
                            </a>
                            <a href="{{ route('transaction-rules.index') }}" class="sidebar-nav-item {{ request()->routeIs('transaction-rules.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                </svg>
                                <span>Aturan Transaksi</span>
                            </a>
                            @if ($currentSpace && !$currentSpace->isPersonal())
                                <a href="{{ route('members.index') }}" class="sidebar-nav-item {{ request()->routeIs('members.*') ? 'active' : '' }}">
                                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                    </svg>
                                    <span>Member</span>
                                </a>
                            @endif
                            <a href="{{ route('currencies.index') }}" class="sidebar-nav-item {{ request()->routeIs('currencies.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253" />
                                </svg>
                                <span>Mata Uang</span>
                            </a>
                            <a href="{{ route('spaces.index') }}" class="sidebar-nav-item {{ request()->routeIs('spaces.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                                </svg>
                                <span>Ruang Keuangan</span>
                            </a>
                            <a href="{{ route('activity-logs.index') }}" class="sidebar-nav-item {{ request()->routeIs('activity-logs.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                                <span>Log Aktivitas</span>
                            </a>
                            <a href="{{ route('profile.edit') }}" class="sidebar-nav-item {{ request()->routeIs('profile.*') ? 'active' : '' }}">
                                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                                <span>Profil Pengguna</span>
                            </a>
                        </div>
                    </details>
                </div>
            </nav>

            <div class="mt-auto pt-3 border-t border-line flex-shrink-0 space-y-2.5">
                <div class="flex items-center justify-between gap-2 px-2 py-1.5 text-[11px] text-muted">
                    <span id="sidebarLiveDate" class="truncate">{{ now()->translatedFormat('D, d M Y') }}</span>
                    <span id="sidebarLiveTime" class="tabular-nums font-semibold text-charcoal shrink-0">{{ now()->format('H:i:s') }}</span>
                </div>

                <div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-panel border border-line">
                    <div class="flex items-center gap-2 min-w-0">
                        <span id="currentThemeIcon" class="text-forest inline-flex items-center justify-center shrink-0" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z" />
                            </svg>
                        </span>
                        <span class="text-xs font-semibold text-charcoal truncate" id="currentThemeLabel">Sistem</span>
                    </div>
                    <div class="inline-flex rounded-md p-0.5 bg-cream border border-line gap-0.5 shrink-0" role="radiogroup" aria-label="Pilih tema tampilan">
                        <button type="button" role="radio" aria-checked="false" onclick="setArusTheme('light')" class="min-w-[44px] min-h-[44px] lg:min-w-[28px] lg:min-h-[28px] px-1.5 rounded border border-transparent cursor-pointer hover:bg-panel text-charcoal inline-flex items-center justify-center transition" data-theme-value="light" title="Mode Terang" aria-label="Mode Terang">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                            </svg>
                        </button>
                        <button type="button" role="radio" aria-checked="false" onclick="setArusTheme('dark')" class="min-w-[44px] min-h-[44px] lg:min-w-[28px] lg:min-h-[28px] px-1.5 rounded border border-transparent cursor-pointer hover:bg-panel text-charcoal inline-flex items-center justify-center transition" data-theme-value="dark" title="Mode Gelap" aria-label="Mode Gelap">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                            </svg>
                        </button>
                        <button type="button" role="radio" aria-checked="true" onclick="setArusTheme('system')" class="min-w-[44px] min-h-[44px] lg:min-w-[28px] lg:min-h-[28px] px-1.5 rounded border border-transparent cursor-pointer hover:bg-panel text-charcoal inline-flex items-center justify-center transition" data-theme-value="system" title="Ikuti Sistem" aria-label="Ikuti Sistem">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 p-1.5 rounded-lg hover:bg-panel border border-transparent hover:border-line transition">
                    <span class="avatar-circle">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <span class="block truncate text-xs font-bold text-charcoal leading-tight">{{ auth()->user()->name }}</span>
                        <span class="block truncate text-[11px] text-muted leading-tight mt-0.5">{{ auth()->user()->email }}</span>
                    </div>
                </a>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full text-center min-h-[44px] lg:min-h-[36px] py-2 text-xs font-semibold text-red hover:bg-red/10 rounded-lg transition cursor-pointer inline-flex items-center justify-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                        </svg>
                        <span>Keluar Akun</span>
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex-1 flex flex-col min-w-0">
            <header class="app-topbar px-3 sm:px-6 lg:px-8 flex items-center justify-between gap-2.5 sticky top-0 z-20">
                <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                    <button type="button" id="mobileSidebarToggleBtn" aria-expanded="false" aria-controls="appSidebar" class="lg:hidden min-w-[44px] min-h-[44px] px-2.5 inline-flex items-center justify-center gap-1.5 rounded-lg border border-line bg-panel text-charcoal hover:bg-cream transition-colors shrink-0 cursor-pointer" onclick="toggleSidebar()" aria-label="Buka menu navigasi">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                        </svg>
                        <span class="text-xs font-semibold">Menu</span>
                    </button>

                    <div class="relative max-w-sm lg:max-w-md w-full hidden md:block">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-muted" aria-hidden="true">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </span>
                        <input
                            type="search"
                            id="globalSearchInput"
                            value="{{ request()->routeIs('transactions.index') ? request('search') : '' }}"
                            placeholder="Cari transaksi, rekening, menu..."
                            aria-label="Pencarian global"
                            class="field-input pl-9 pr-12 text-xs h-9 rounded-lg w-full bg-panel cursor-pointer"
                            style="padding-left: 36px !important; padding-right: 48px !important;"
                            onclick="window.openAdvancedSearchModal && window.openAdvancedSearchModal({ initialQuery: this.value })"
                            oninput="window.openAdvancedSearchModal && window.openAdvancedSearchModal({ initialQuery: this.value })"
                            onkeydown="if(event.key==='Enter'){ event.preventDefault(); window.openAdvancedSearchModal && window.openAdvancedSearchModal({ initialQuery: this.value }); }"
                        />
                        <div class="absolute inset-y-0 right-0 pr-2 flex items-center pointer-events-none">
                            <kbd class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-cream text-muted border border-line">⌘K</kbd>
                        </div>
                    </div>

                    <div class="text-xs truncate md:hidden min-w-0">
                        <span class="font-serif text-base text-charcoal block truncate leading-tight">{{ $title ?? 'Dashboard' }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        id="mobileSearchToggle"
                        onclick="window.openAdvancedSearchModal && window.openAdvancedSearchModal()"
                        class="md:hidden min-w-[44px] min-h-[44px] rounded-lg border border-line bg-panel text-muted hover:text-charcoal hover:bg-cream transition inline-flex items-center justify-center cursor-pointer"
                        title="Pencarian Lanjutan"
                        aria-label="Buka pencarian lanjutan"
                        aria-expanded="false"
                        aria-controls="globalAdvancedSearchModal"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </button>

                    <button
                        type="button"
                        id="masterPrivacyToggle"
                        onclick="toggleMasterPrivacy()"
                        class="master-privacy-toggle min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:h-9 inline-flex items-center justify-center gap-1.5 px-2.5 border border-line rounded-lg text-xs font-semibold text-charcoal bg-panel hover:bg-cream transition cursor-pointer"
                        title="Sembunyikan / Tampilkan Semua Saldo (Master, Tekan 'H')"
                        aria-label="Sembunyikan atau Tampilkan Semua Saldo"
                    >
                        <span class="privacy-toggle-icon text-muted flex items-center justify-center">
                            <svg class="w-4 h-4 lg:w-3.5 lg:h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </span>
                        <span class="privacy-toggle-text hidden xl:inline text-xs">Sembunyikan</span>
                        <kbd class="hidden xl:inline-block text-[10px] font-mono px-1 rounded bg-cream text-muted border border-line">H</kbd>
                    </button>

                    <button
                        type="button"
                        onclick="openQuickTransactionModal()"
                        class="min-w-[44px] min-h-[44px] lg:min-w-0 lg:min-h-0 lg:h-9 inline-flex items-center justify-center gap-1.5 px-3 bg-forest text-white rounded-lg text-xs font-semibold hover:bg-forest-hover transition cursor-pointer"
                        title="Catat Cepat Transaksi (Tekan 'C' untuk membuka kapan saja)"
                        aria-label="Catat Cepat Transaksi"
                    >
                        <svg class="w-4 h-4 lg:w-3.5 lg:h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span class="hidden sm:inline">Catat Cepat</span>
                        <kbd class="hidden lg:inline-block text-[10px] font-mono px-1 rounded bg-white/15 text-white/90">C</kbd>
                    </button>

                    <a
                        href="{{ route('transactions.create') }}"
                        class="min-h-[44px] lg:min-h-0 lg:h-9 items-center gap-1 px-3 border border-line bg-panel text-charcoal hover:bg-cream rounded-lg text-xs font-semibold transition hidden xl:inline-flex"
                        title="Form Transaksi Lengkap"
                    >
                        Form Lengkap
                    </a>
                </div>
            </header>

            <main id="main-content" tabindex="-1" class="flex-1 p-4 sm:p-6 lg:p-8 w-full max-w-[1440px] mx-auto space-y-6 focus:outline-none">
                @if (session('success') || session('status'))
                    <div class="rounded-lg bg-forest-light border border-forest/30 p-3.5 text-xs text-forest flex items-center justify-between gap-3" role="alert">
                        <div class="flex items-center gap-2 font-medium">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            <span>{{ session('success') ?? session('status') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="min-w-[44px] min-h-[44px] sm:min-w-[28px] sm:min-h-[28px] -my-2 -mr-2 sm:my-0 sm:mr-0 inline-flex items-center justify-center rounded text-forest font-bold text-sm cursor-pointer hover:bg-forest/10" aria-label="Tutup notifikasi">&times;</button>
                    </div>
                @endif

                @if (session('warning'))
                    <div class="rounded-lg bg-ochre-soft border border-ochre/30 p-3.5 text-xs text-ochre flex items-center justify-between gap-3" role="alert">
                        <div class="flex items-center gap-2 font-medium">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                            </svg>
                            <span>{{ session('warning') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="min-w-[44px] min-h-[44px] sm:min-w-[28px] sm:min-h-[28px] -my-2 -mr-2 sm:my-0 sm:mr-0 inline-flex items-center justify-center rounded text-ochre font-bold text-sm cursor-pointer hover:bg-ochre/10" aria-label="Tutup notifikasi">&times;</button>
                    </div>
                @endif

                @if (session('error'))
                    <div class="rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 p-3.5 text-xs text-rose-800 dark:text-rose-200 flex items-center justify-between gap-3" role="alert">
                        <div class="flex items-center gap-2 font-medium">
                            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                            </svg>
                            <span>{{ session('error') }}</span>
                        </div>
                        <button type="button" onclick="this.parentElement.remove()" class="min-w-[44px] min-h-[44px] sm:min-w-[28px] sm:min-h-[28px] -my-2 -mr-2 sm:my-0 sm:mr-0 inline-flex items-center justify-center rounded text-rose-700 dark:text-rose-300 font-bold text-sm cursor-pointer hover:bg-rose-500/10" aria-label="Tutup notifikasi">&times;</button>
                    </div>
                @endif

                @if (session('wa_direct_link') && ! request()->routeIs('reminders.index'))
                    <div class="rounded-lg bg-forest-light border border-forest/30 p-3.5 text-xs text-forest flex flex-col sm:flex-row sm:items-center justify-between gap-3" role="status">
                        <div>
                            <strong class="block">Pesan WhatsApp Siap Dikirim</strong>
                            @if (session('wa_direct_recipient'))
                                <span class="text-[11px] opacity-90">Tujuan: {{ session('wa_direct_recipient') }}</span>
                            @endif
                        </div>
                        <a
                            href="{{ session('wa_direct_link') }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            style="background-color:#14533C;color:#FFFFFF;"
                            class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-lg text-xs font-bold inline-flex items-center justify-center shrink-0 hover:opacity-95 transition"
                        >
                            Buka WhatsApp Sekarang
                        </a>
                    </div>
                @endif

                {{ $slot }}
            </main>

            <footer class="px-6 py-4 mb-[calc(4.75rem+env(safe-area-inset-bottom,0px))] lg:mb-0 text-center text-xs text-muted border-t border-line bg-sidebar/40">
                &copy; {{ date('Y') }} ARUS. Ruang Pencatatan Keuangan Terarah.
            </footer>
        </div>
    </div>

    <nav class="mobile-bottom-nav fixed bottom-0 inset-x-0 z-30 lg:hidden" aria-label="Navigasi cepat mobile">
        <div class="grid grid-cols-5 items-center gap-1 px-2 py-1.5 max-w-lg mx-auto">
            <a href="{{ route('dashboard') }}" class="mobile-bottom-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                </svg>
                <span>Ringkasan</span>
            </a>
            <a href="{{ route('transactions.index') }}" class="mobile-bottom-link {{ request()->routeIs('transactions.*') ? 'active' : '' }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 17.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                </svg>
                <span>Transaksi</span>
            </a>
            <button type="button" onclick="openQuickTransactionModal()" class="flex flex-col items-center justify-center min-h-[48px] min-w-[44px] rounded-lg bg-forest text-white font-semibold text-[10.5px] gap-0.5 cursor-pointer hover:bg-forest-hover transition" aria-label="Catat Cepat Transaksi">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Catat</span>
            </button>
            <a href="{{ route('accounts.index') }}" class="mobile-bottom-link {{ request()->routeIs('accounts.*') ? 'active' : '' }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-6.75 3h18a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" />
                </svg>
                <span>Rekening</span>
            </a>
            <a href="{{ route('budgets.index') }}" class="mobile-bottom-link {{ request()->routeIs('budgets.*') ? 'active' : '' }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span>Anggaran</span>
            </a>
        </div>
    </nav>

    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('appSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            const toggleBtn = document.getElementById('mobileSidebarToggleBtn');
            if (sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
                document.body.classList.add('overflow-hidden', 'lg:overflow-auto');
                toggleBtn?.setAttribute('aria-expanded', 'true');
                sidebar.querySelector('button, a')?.focus();
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
                document.body.classList.remove('overflow-hidden', 'lg:overflow-auto');
                toggleBtn?.setAttribute('aria-expanded', 'false');
                if (window.innerWidth < 1024) {
                    toggleBtn?.focus();
                }
            }
        }

        function toggleDropdown(menuId) {
            const menu = document.getElementById(menuId);
            const toggleBtn = document.getElementById('workspaceDropdownToggle');
            const isHidden = menu.classList.contains('hidden');

            document.querySelectorAll('#workspaceDropdown, #themeMenu').forEach(el => {
                if (el.id !== menuId) el.classList.add('hidden');
            });

            if (isHidden) {
                menu.classList.remove('hidden');
                if (menuId === 'workspaceDropdown' && toggleBtn) {
                    toggleBtn.setAttribute('aria-expanded', 'true');
                }
            } else {
                menu.classList.add('hidden');
                if (menuId === 'workspaceDropdown' && toggleBtn) {
                    toggleBtn.setAttribute('aria-expanded', 'false');
                }
            }
        }

        window.addEventListener('click', function(e) {
            if (!document.getElementById('workspaceDropdownContainer')?.contains(e.target)) {
                document.getElementById('workspaceDropdown')?.classList.add('hidden');
                document.getElementById('workspaceDropdownToggle')?.setAttribute('aria-expanded', 'false');
            }
        });

        const PRIVACY_ICON_OPEN = '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>';
        const PRIVACY_ICON_SLASH = '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" /></svg>';

        function isMasterHidden() {
            return localStorage.getItem('arus_hide_balances') === 'true';
        }

        function setupBalanceInteractiveAttributes(el, isMasked) {
            const interactiveParent = el.parentElement?.closest('a, button, [onclick]');
            el.setAttribute('role', 'button');
            el.setAttribute('tabindex', '0');
            el.setAttribute('aria-pressed', isMasked ? 'false' : 'true');

            if (isMasked) {
                el.setAttribute('aria-label', 'Saldo disembunyikan. Klik untuk menampilkan saldo.');
                el.setAttribute('title', 'Klik untuk menampilkan saldo');
            } else {
                el.removeAttribute('aria-label');
                if (interactiveParent) {
                    el.removeAttribute('title');
                } else {
                    el.setAttribute('title', 'Klik untuk menyembunyikan saldo');
                }
            }
        }

        function maskElement(el) {
            if (!el.hasAttribute('data-raw-value')) {
                el.setAttribute('data-raw-value', el.textContent.trim());
            }
            const raw = el.getAttribute('data-raw-value') || '';
            const trimmed = raw.trim();
            if (/^\+\s*Rp\b/i.test(trimmed)) {
                el.textContent = '+Rp ••••••••';
            } else if (/^-\s*Rp\b/i.test(trimmed)) {
                el.textContent = '-Rp ••••••••';
            } else if (/^⇄\s*Rp\b/i.test(trimmed)) {
                el.textContent = '⇄ Rp ••••••••';
            } else if (/^Rp\.?\s*-?[0-9.,]+$/i.test(trimmed)) {
                el.textContent = /^Rp\.?\s*-/i.test(trimmed) ? '-Rp ••••••••' : 'Rp ••••••••';
            } else if (/Rp\.?\s?-?[0-9.,]+/i.test(raw)) {
                el.textContent = raw.replace(/Rp\.?\s?-?[0-9.,]+/gi, 'Rp ••••••••');
            } else {
                el.textContent = '••••••••';
            }
            el.classList.add('privacy-masked');
            setupBalanceInteractiveAttributes(el, true);
        }

        function unmaskElement(el) {
            if (el.hasAttribute('data-raw-value')) {
                el.textContent = el.getAttribute('data-raw-value');
            }
            el.classList.remove('privacy-masked');
            setupBalanceInteractiveAttributes(el, false);
        }

        function updateToggleBtnUI(btn, isHidden, isMaster = false) {
            if (!btn) return;
            const icon = btn.querySelector('.privacy-toggle-icon');
            const text = btn.querySelector('.privacy-toggle-text');
            if (icon) {
                icon.innerHTML = isHidden ? PRIVACY_ICON_SLASH : PRIVACY_ICON_OPEN;
            }
            if (text && !text.classList.contains('hidden-label-keep')) {
                text.textContent = isHidden ? 'Tampilkan' : 'Sembunyikan';
            }
            if (isMaster) {
                btn.setAttribute('title', isHidden ? 'Tampilkan Semua Saldo (Master, Tekan H)' : 'Sembunyikan Semua Saldo (Master, Tekan H)');
                btn.setAttribute('aria-label', isHidden ? 'Tampilkan Semua Saldo' : 'Sembunyikan Semua Saldo');
            } else {
                btn.setAttribute('title', isHidden ? 'Tampilkan Saldo Bagian Ini' : 'Sembunyikan Saldo Bagian Ini');
                btn.setAttribute('aria-label', isHidden ? 'Tampilkan Saldo Bagian Ini' : 'Sembunyikan Saldo Bagian Ini');
            }
        }

        function resolvePrivacyToggleContainer(btn, explicitScope = null) {
            if (explicitScope) {
                return typeof explicitScope === 'string'
                    ? (document.getElementById(explicitScope) || document.querySelector(`[data-privacy-scope="${explicitScope}"]`) || document.querySelector(explicitScope))
                    : explicitScope;
            }
            if (!btn) return null;

            const onclickAttr = btn.getAttribute('onclick') || '';
            const scopeMatch = onclickAttr.match(/toggleCardPrivacy\(\s*this\s*,\s*(['"])(.*?)\1/);
            if (scopeMatch && scopeMatch[2]) {
                const selector = scopeMatch[2].replace(/\\'/g, "'").replace(/\\"/g, '"');
                const resolved = document.getElementById(selector) || document.querySelector(`[data-privacy-scope="${selector}"]`) || document.querySelector(selector);
                if (resolved) return resolved;
            }

            const targetAttr = btn.getAttribute('data-privacy-target');
            if (targetAttr) {
                const resolved = document.getElementById(targetAttr) || document.querySelector(`[data-privacy-scope="${targetAttr}"]`) || document.querySelector(targetAttr);
                if (resolved) return resolved;
            }

            return btn.closest('[data-privacy-scope], .privacy-scope, .panel-card, .metric-card, .stat-folder-card') || btn.parentElement;
        }

        function syncCardToggleButtons() {
            document.querySelectorAll('.privacy-card-toggle, [data-privacy-card-toggle], [onclick*="toggleCardPrivacy"]').forEach(btn => {
                const container = resolvePrivacyToggleContainer(btn);
                if (container) {
                    const hasMasked = container.querySelector('.privacy-masked') !== null;
                    updateToggleBtnUI(btn, hasMasked, false);
                }
            });
        }

        function toggleSingleBalance(el) {
            if (!el) return;
            if (el.classList.contains('privacy-masked')) {
                unmaskElement(el);
            } else {
                maskElement(el);
            }
            syncCardToggleButtons();
        }
        window.toggleSingleBalance = toggleSingleBalance;

        function toggleMasterPrivacy() {
            setMasterPrivacy(!isMasterHidden());
        }
        window.toggleMasterPrivacy = toggleMasterPrivacy;
        window.toggleBalanceVisibility = toggleMasterPrivacy;

        function setMasterPrivacy(hide) {
            localStorage.setItem('arus_hide_balances', hide ? 'true' : 'false');

            Object.keys(localStorage).forEach(key => {
                if (key.startsWith('arus_scope_privacy_')) {
                    localStorage.removeItem(key);
                }
            });

            document.querySelectorAll('.privacy-balance').forEach(el => {
                if (hide) {
                    maskElement(el);
                } else {
                    unmaskElement(el);
                }
            });

            document.querySelectorAll('.master-privacy-toggle, #masterPrivacyToggle, .privacy-toggle-btn').forEach(btn => {
                updateToggleBtnUI(btn, hide, true);
            });

            syncCardToggleButtons();
        }

        function toggleCardPrivacy(btn, explicitScope) {
            const container = resolvePrivacyToggleContainer(btn, explicitScope);
            if (!container) return;

            const balances = container.querySelectorAll('.privacy-balance');
            if (balances.length === 0) return;

            const isCurrentlyMasked = Array.from(balances).some(el => el.classList.contains('privacy-masked'));
            const willHide = !isCurrentlyMasked;

            balances.forEach(el => {
                if (willHide) {
                    maskElement(el);
                } else {
                    unmaskElement(el);
                }
            });

            const cardBtns = container.querySelectorAll('.privacy-card-toggle, [data-privacy-card-toggle]');
            cardBtns.forEach(b => updateToggleBtnUI(b, willHide, false));
            if (btn && !container.contains(btn)) {
                updateToggleBtnUI(btn, willHide, false);
            }

            const scopeId = container.getAttribute('data-privacy-scope') || container.id;
            if (scopeId) {
                localStorage.setItem('arus_scope_privacy_' + scopeId, willHide ? 'hidden' : 'shown');
            }
            syncCardToggleButtons();
        }
        window.toggleCardPrivacy = toggleCardPrivacy;

        function syncPrivacyContainer(container) {
            if (!container) return;
            const masterHidden = isMasterHidden();
            container.querySelectorAll('.privacy-balance').forEach(el => {
                if (masterHidden) {
                    maskElement(el);
                } else {
                    unmaskElement(el);
                }
            });
            syncCardToggleButtons();
        }
        window.syncPrivacyContainer = syncPrivacyContainer;

        function initPrivacySystem() {
            const masterHidden = isMasterHidden();

            document.querySelectorAll('.privacy-balance').forEach(el => {
                if (masterHidden) {
                    maskElement(el);
                } else {
                    unmaskElement(el);
                }
            });

            document.querySelectorAll('[data-privacy-scope], .privacy-scope').forEach(container => {
                const scopeId = container.getAttribute('data-privacy-scope') || container.id;
                if (scopeId) {
                    const saved = localStorage.getItem('arus_scope_privacy_' + scopeId);
                    if (saved === 'hidden') {
                        container.querySelectorAll('.privacy-balance').forEach(maskElement);
                    } else if (saved === 'shown') {
                        container.querySelectorAll('.privacy-balance').forEach(unmaskElement);
                    }
                }
            });

            document.querySelectorAll('.master-privacy-toggle, #masterPrivacyToggle, .privacy-toggle-btn').forEach(btn => {
                updateToggleBtnUI(btn, masterHidden, true);
            });

            syncCardToggleButtons();
        }
        window.initPrivacySystem = initPrivacySystem;

        // Capture phase ensures clicking a masked balance inside a link or card reveals it first.
        document.addEventListener('click', function(e) {
            const balanceEl = e.target.closest ? e.target.closest('.privacy-balance') : null;
            if (!balanceEl) return;

            const selection = window.getSelection();
            if (selection && selection.toString().trim().length > 0) {
                const anchorInside = selection.anchorNode && balanceEl.contains(selection.anchorNode);
                const focusInside = selection.focusNode && balanceEl.contains(selection.focusNode);
                if (anchorInside || focusInside) {
                    return;
                }
            }

            const interactiveParent = balanceEl.parentElement?.closest('a, button, [onclick]');
            if (interactiveParent && !balanceEl.classList.contains('privacy-masked')) {
                return;
            }

            if (interactiveParent) {
                e.preventDefault();
                e.stopPropagation();
            }

            toggleSingleBalance(balanceEl);
        }, true);

        document.addEventListener('keydown', function(e) {
            const balanceEl = e.target.closest ? e.target.closest('.privacy-balance') : null;
            if (!balanceEl) return;

            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                e.stopPropagation();
                toggleSingleBalance(balanceEl);
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            initPrivacySystem();
        });

        document.addEventListener('focusin', function(e) {
            const target = e.target;
            if (target && target.matches && (
                target.matches('#openingBalanceDisplay, #amountDisplay, #quickModalAmountDisplay, #budget_limit_amount, #edit_budget_limit_amount, #recurringAmount, #editAmount, #modalAmount') ||
                target.matches('input[inputmode="numeric"], input[name="opening_balance"], input[name="amount"], input[name="limit_amount"]')
            )) {
                setTimeout(() => {
                    if (document.activeElement === target && typeof target.select === 'function') {
                        target.select();
                    }
                }, 10);
            }
        });

        document.addEventListener('click', function(e) {
            const target = e.target;
            if (target && target.matches && (
                target.matches('#openingBalanceDisplay, #amountDisplay, #quickModalAmountDisplay, #budget_limit_amount, #edit_budget_limit_amount, #recurringAmount, #editAmount, #modalAmount') ||
                target.matches('input[inputmode="numeric"], input[name="opening_balance"], input[name="amount"], input[name="limit_amount"]')
            )) {
                if (typeof target.select === 'function') {
                    target.select();
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if ((e.metaKey || e.ctrlKey) && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                if (typeof window.openAdvancedSearchModal === 'function') {
                    window.openAdvancedSearchModal();
                }
            }
            if ((e.key === 'h' || e.key === 'H') && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
                e.preventDefault();
                toggleBalanceVisibility();
            }
            if (e.key === 'Escape') {
                document.getElementById('workspaceDropdown')?.classList.add('hidden');
                document.getElementById('workspaceDropdownToggle')?.setAttribute('aria-expanded', 'false');
                document.getElementById('themeMenu')?.classList.add('hidden');
                if (typeof window.closeAdvancedSearchModal === 'function') {
                    window.closeAdvancedSearchModal();
                }
                const sidebar = document.getElementById('appSidebar');
                const backdrop = document.getElementById('sidebarBackdrop');
                const toggleBtn = document.getElementById('mobileSidebarToggleBtn');
                if (!sidebar.classList.contains('-translate-x-full') && window.innerWidth < 1024) {
                    sidebar.classList.add('-translate-x-full');
                    backdrop.classList.add('hidden');
                    document.body.classList.remove('overflow-hidden', 'lg:overflow-auto');
                    toggleBtn?.setAttribute('aria-expanded', 'false');
                    toggleBtn?.focus();
                }
            }
        });
    </script>

    <x-quick-transaction-modal />
    <x-advanced-search-modal />
    <x-confirm-modal />
    <x-direct-reminder-modal />

    @stack('scripts')
</body>
</html>
