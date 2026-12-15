@props([
    'title' => null,
    'description' => null,
])
@php
    $metaDescription = $description ?? 'ARUS Keuangan adalah aplikasi manajemen keuangan pribadi dan bersama untuk mencatat transaksi, anggaran, tagihan, cicilan, dan proyeksi arus kas.';
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Masuk' }} - ARUS Keuangan</title>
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
    @vite(['resources/css/guest.css', 'resources/js/guest.js'])
</head>
<body class="min-h-full flex flex-col justify-center pt-16 pb-10 sm:py-12 px-4 sm:px-6 lg:px-8 bg-ivory text-charcoal antialiased relative">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2.5 focus:rounded-lg focus:bg-forest focus:text-white focus:text-xs focus:font-bold focus:shadow-lg">
        Langsung ke konten utama
    </a>

    <!-- Guest Theme Toggle Button -->
    <header class="absolute top-3.5 right-3.5 sm:top-5 sm:right-5">
        <button type="button" id="guestThemeBtn" class="min-w-[44px] min-h-[44px] sm:min-w-0 sm:min-h-0 p-2 rounded-lg border border-line bg-panel text-charcoal hover:bg-cream cursor-pointer text-xs inline-flex items-center justify-center gap-1.5" aria-label="Ganti tema tampilan">
            <span id="guestThemeIcon" aria-hidden="true">🌙</span>
        </button>
    </header>

    <main id="main-content" tabindex="-1" class="sm:mx-auto sm:w-full sm:max-w-md focus:outline-none">
        <!-- Brand Header matching prototype -->
        <div class="flex items-center justify-center gap-3 mb-8">
            <img src="{{ asset('arus-logo.svg') }}" alt="" width="36" height="36" class="arus-logo">
            <div>
                <span class="font-serif text-3xl text-forest tracking-tight block leading-none">arus</span>
                <span class="block text-[9px] font-bold tracking-[2px] text-muted uppercase mt-1">PERSONAL FINANCE</span>
            </div>
        </div>

        @if (session('success'))
            <div class="mb-4 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 p-4 text-xs text-emerald-800 dark:text-emerald-300" role="alert">
                {{ session('success') }}
            </div>
        @endif

        @if (session('warning'))
            <div class="mb-4 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 p-4 text-xs text-amber-800 dark:text-amber-300" role="alert">
                {{ session('warning') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 p-4 text-xs text-rose-800 dark:text-rose-300" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <div class="panel-card shadow-xs">
            {{ $slot }}
        </div>
    </main>

    <footer class="mt-8 text-center text-xs text-muted sm:mx-auto sm:w-full sm:max-w-md">
        &copy; {{ date('Y') }} ARUS. Ruang Keuangan Tenang dan Terarah.
    </footer>
</body>
</html>
