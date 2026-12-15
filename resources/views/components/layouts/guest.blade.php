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
<body class="min-h-full bg-ivory text-charcoal antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2.5 focus:rounded-lg focus:bg-forest focus:text-white focus:text-xs focus:font-bold focus:shadow-lg">
        Langsung ke konten utama
    </a>

    <div class="min-h-screen grid grid-cols-1 lg:grid-cols-12">
        <aside class="hidden lg:flex lg:col-span-5 guest-editorial-panel flex-col justify-between p-10 xl:p-14" aria-label="Ringkasan ARUS">
            <div class="flex items-center gap-3">
                <img src="{{ asset('arus-logo.svg') }}" alt="" width="38" height="38" class="arus-logo">
                <div>
                    <span class="font-serif text-2xl text-white tracking-tight block leading-none">ARUS</span>
                    <span class="block text-[11px] font-medium text-[#CBE6DA] mt-0.5">Buku Kas &amp; Arus</span>
                </div>
            </div>

            <div class="space-y-8 my-auto py-10 max-w-md">
                <div class="space-y-3">
                    <h2 class="font-serif text-3xl xl:text-4xl font-normal text-white leading-tight">
                        Catat arus kas dengan tenang, lihat posisi keuangan tanpa tebakan.
                    </h2>
                    <p class="text-sm text-[#CBE6DA] leading-relaxed">
                        ARUS memisahkan pencatatan ruang personal dan ruang bersama, menghitung saldo aktual lintas rekening, dan memproyeksikan tagihan mendatang dalam satu buku kas terstruktur.
                    </p>
                </div>

                <dl class="divide-y guest-editorial-rule border-y guest-editorial-rule text-xs">
                    <div class="py-3.5 flex items-baseline justify-between gap-4">
                        <dt class="font-semibold text-white">Ruang Personal &amp; Bersama</dt>
                        <dd class="text-[#CBE6DA] text-right">Data terpisah sesuai peran</dd>
                    </div>
                    <div class="py-3.5 flex items-baseline justify-between gap-4">
                        <dt class="font-semibold text-white">Anggaran &amp; Jadwal Rutin</dt>
                        <dd class="text-[#CBE6DA] text-right">Batas bulanan dan pengingat tempo</dd>
                    </div>
                    <div class="py-3.5 flex items-baseline justify-between gap-4">
                        <dt class="font-semibold text-white">Kredit, Cicilan &amp; Proyeksi</dt>
                        <dd class="text-[#CBE6DA] text-right">Limit terpisah dari saldo kas</dd>
                    </div>
                </dl>
            </div>

            <p class="text-xs text-[#CBE6DA] m-0">
                Aplikasi pencatatan mandiri. ARUS tidak terhubung ke sistem perbankan otomatis.
            </p>
        </aside>

        <div class="lg:col-span-7 flex flex-col min-h-screen relative">
            <header class="flex items-center justify-between gap-3 px-4 sm:px-8 py-4 sm:py-5">
                <div class="flex items-center gap-2.5 lg:invisible">
                    <img src="{{ asset('arus-logo.svg') }}" alt="" width="34" height="34" class="arus-logo">
                    <div>
                        <span class="font-serif text-xl text-forest tracking-tight block leading-none">ARUS</span>
                        <span class="block text-[10.5px] font-medium text-muted mt-0.5 leading-none">Buku Kas &amp; Arus</span>
                    </div>
                </div>

                <button type="button" id="guestThemeBtn" class="min-w-[44px] min-h-[44px] sm:min-h-[38px] px-3 rounded-lg border border-line bg-panel text-charcoal hover:bg-cream cursor-pointer text-xs font-semibold inline-flex items-center justify-center gap-2 transition" aria-label="Ganti tema tampilan">
                    <span id="guestThemeIcon" class="text-forest inline-flex items-center" aria-hidden="true"></span>
                    <span id="guestThemeLabel" class="hidden sm:inline">Mode Gelap</span>
                </button>
            </header>

            <main id="main-content" tabindex="-1" class="flex-1 flex flex-col justify-center w-full max-w-[440px] mx-auto px-4 sm:px-6 py-4 sm:py-8 focus:outline-none">
                @if (session('success'))
                    <div class="mb-4 rounded-lg bg-forest-light border border-forest/30 p-3.5 text-xs text-forest flex items-center gap-2" role="alert">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                @if (session('warning'))
                    <div class="mb-4 rounded-lg bg-ochre-soft border border-ochre/30 p-3.5 text-xs text-ochre flex items-center gap-2" role="alert">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                        <span>{{ session('warning') }}</span>
                    </div>
                @endif

                @if (session('error'))
                    <div class="mb-4 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 p-3.5 text-xs text-rose-800 dark:text-rose-200 flex items-center gap-2" role="alert">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <div class="panel-card p-6 sm:p-8">
                    {{ $slot }}
                </div>
            </main>

            <footer class="py-5 px-4 text-center text-xs text-muted">
                &copy; {{ date('Y') }} ARUS. Ruang Keuangan Tenang dan Terarah.
            </footer>
        </div>
    </div>
</body>
</html>
