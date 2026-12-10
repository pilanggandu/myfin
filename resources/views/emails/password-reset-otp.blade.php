<x-emails.layout
    title="Kode OTP Reset Kata Sandi - ARUS"
    :preheader="'Kode OTP reset kata sandi ARUS Anda: ' . $otpCode . '. Berlaku selama ' . $expiresMinutes . ' menit.'"
    heading="Permintaan Reset Kata Sandi"
    footer-note="Email keamanan ini dikirim otomatis terkait permintaan reset kata sandi akun ARUS Anda."
>
    <p class="email-heading-text" style="margin:0 0 8px 0;font-size:16px;font-weight:700;line-height:1.4;color:#17212D;">
        Halo, {{ $name }}
    </p>

    <p class="email-body-text" style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#334155;">
        Kami menerima permintaan untuk mengatur ulang kata sandi akun ARUS Anda. Gunakan 6 digit kode verifikasi berikut untuk melanjutkan:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px 0;">
        <tr>
            <td align="center" class="email-box" bgcolor="#F0F5FA" style="background-color:#F0F5FA;border:1px solid #9AB4CD;border-radius:12px;padding:24px 20px;text-align:center;">
                <div class="email-muted-text" style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#526070;margin:0 0 10px 0;">
                    Kode Reset Kata Sandi
                </div>
                <div class="otp-code-text email-accent-text" style="font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,Courier,monospace;font-size:34px;line-height:1.2;font-weight:800;letter-spacing:8px;padding-left:8px;color:#0B4A8B;font-variant-numeric:tabular-nums;margin:0;">
                    {{ $otpCode }}
                </div>
                <div class="email-muted-text" style="font-size:12px;line-height:1.4;color:#526070;margin:12px 0 0 0;">
                    Kode berlaku selama <strong>{{ $expiresMinutes }} menit</strong>
                </div>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td class="email-warning-box" bgcolor="#FFFBEB" style="background-color:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:14px 16px;font-size:13px;line-height:1.6;color:#92400E;">
                <strong style="font-weight:700;">Perhatian Keamanan:</strong> Jika Anda tidak pernah meminta reset kata sandi, akun Anda tetap aman dan Anda dapat mengabaikan email ini. Jangan pernah memberikan kode OTP ini kepada siapa pun.
            </td>
        </tr>
    </table>
</x-emails.layout>
