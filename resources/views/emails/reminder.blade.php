<x-emails.layout
    :title="($subjectTitle ?? 'Pengingat Keuangan') . ' - ARUS'"
    :preheader="\Illuminate\Support\Str::limit($messageText ?? 'Pengingat keuangan ARUS Anda.', 110)"
    :heading="$subjectTitle ?? 'Pengingat Keuangan'"
    footer-note="Pesan ini dikirim otomatis sesuai jadwal dan pengaturan pengingat akun ARUS Anda."
>
    <p class="email-heading-text" style="margin:0 0 8px 0;font-size:16px;font-weight:700;line-height:1.4;color:#17212D;">
        Halo, {{ $userName ?? 'Pengguna ARUS' }}
    </p>

    <p class="email-body-text" style="margin:0 0 18px 0;font-size:14px;line-height:1.65;color:#334155;">
        {{ $introText ?? 'Berikut pengingat keuangan dari ruang aktif Anda di ARUS:' }}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px 0;">
        <tr>
            <td class="email-box" bgcolor="#F0F5FA" style="background-color:#F0F5FA;border:1px solid #C8D7E5;border-radius:10px;padding:16px 18px;font-size:14px;line-height:1.65;color:#17212D;">
                {{ $messageText ?? 'Pastikan untuk memeriksa catatan keuangan Anda secara rutin.' }}
            </td>
        </tr>
    </table>

    @if (!empty($details))
        <p class="email-muted-text" style="margin:0 0 8px 0;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;color:#526070;">
            Rincian Pengingat
        </p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-table-wrap" bgcolor="#FFFFFF" style="width:100%;margin:0 0 24px 0;background-color:#FFFFFF;border:1px solid #C8D7E5;border-radius:10px;border-collapse:separate;overflow:hidden;">
            @foreach ($details as $label => $value)
                @php
                    $isAmount = $label === 'Nominal';
                    $rowBorder = $loop->last ? '' : 'border-bottom:1px solid #E2EDF6;';
                    $rowClass = $loop->last ? '' : 'email-row-border';
                @endphp
                <tr>
                    <td class="details-cell-label email-muted-text {{ $rowClass }}" style="padding:11px 14px;{{ $rowBorder }}font-size:13px;font-weight:500;color:#526070;width:42%;vertical-align:top;">
                        {{ $label }}
                    </td>
                    <td class="details-cell-value {{ $isAmount ? 'email-accent-text' : 'email-heading-text' }} {{ $rowClass }}" style="padding:11px 14px;{{ $rowBorder }}font-size:{{ $isAmount ? '15px' : '13px' }};font-weight:{{ $isAmount ? '700' : '600' }};color:{{ $isAmount ? '#0B4A8B' : '#17212D' }};text-align:right;font-variant-numeric:tabular-nums;vertical-align:top;">
                        {{ $value }}
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 18px 0;">
        <tr>
            <td align="center">
                <a href="{{ $actionUrl ?? url('/dashboard') }}" class="email-cta-btn" style="display:inline-block;background-color:#0B4A8B;color:#FFFFFF;padding:13px 28px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;line-height:1.25;">
                    {{ $actionLabel ?? 'Buka Dashboard ARUS' }}
                </a>
            </td>
        </tr>
    </table>

    <p class="email-muted-text" style="margin:0;font-size:12px;line-height:1.55;color:#526070;text-align:center;">
        Jika tombol di atas tidak berfungsi, salin tautan ini ke browser Anda:<br>
        <a href="{{ $actionUrl ?? url('/dashboard') }}" class="email-accent-text" style="color:#0B4A8B;word-break:break-all;text-decoration:underline;">{{ $actionUrl ?? url('/dashboard') }}</a>
    </p>

    <x-slot:footerActions>
        <a href="{{ $manageUrl ?? url('/reminders') }}" class="email-accent-text" style="color:#0B4A8B;font-weight:600;text-decoration:underline;">
            Kelola jadwal &amp; preferensi pengingat
        </a>
    </x-slot:footerActions>
</x-emails.layout>
