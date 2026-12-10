ARUS - {!! $subjectTitle ?? 'Pengingat Keuangan' !!}
==================================================

Halo, {!! $userName ?? 'Pengguna ARUS' !!}

{!! $introText ?? 'Berikut pengingat keuangan dari ruang aktif Anda di ARUS:' !!}

{!! $messageText ?? 'Pastikan untuk memeriksa catatan keuangan Anda secara rutin.' !!}
@if (!empty($details))

Rincian Pengingat:
@foreach ($details as $label => $value)
- {!! $label !!}: {!! $value !!}
@endforeach
@endif

{!! $actionLabel ?? 'Buka Dashboard ARUS' !!}: {!! $actionUrl ?? url('/dashboard') !!}
Kelola jadwal & preferensi pengingat: {!! $manageUrl ?? url('/reminders') !!}

---
Pesan ini dikirim otomatis sesuai jadwal dan pengaturan pengingat akun ARUS Anda.
(c) {{ date('Y') }} ARUS. Ruang Pencatatan Keuangan Terarah.
