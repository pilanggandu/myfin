<x-layouts.guest
    title="Lupa Kata Sandi"
    description="Atur ulang kata sandi akun ARUS Keuangan Anda melalui kode verifikasi OTP email."
>
    <div class="mb-6">
        <h1 class="text-2xl font-serif text-charcoal font-normal">Lupa Kata Sandi?</h1>
        <p class="text-xs text-muted mt-1.5 leading-relaxed">
            Masukkan alamat email yang terdaftar pada akun Anda. Kami akan mengirimkan 6 digit kode OTP untuk mengatur ulang kata sandi.
        </p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" novalidate class="space-y-4">
        @csrf

        <x-input
            name="email"
            label="Alamat Email Akun"
            type="email"
            placeholder="nama@email.com"
            required
            autofocus
            value="{{ old('email', session('password_reset_email')) }}"
            autocomplete="email"
        />

        <div class="pt-1">
            <x-button type="submit" class="w-full min-h-[44px] sm:min-h-[40px]">
                Kirim Kode OTP Reset
            </x-button>
        </div>
    </form>

    <div class="mt-6 pt-5 border-t border-line text-center">
        <p class="text-xs text-muted">
            Ingat kata sandi akun Anda?
            <a href="{{ route('login') }}" class="font-bold text-forest hover:underline inline-flex items-center min-h-[44px] sm:min-h-0 px-1">
                Kembali ke Halaman Masuk
            </a>
        </p>
    </div>
</x-layouts.guest>
