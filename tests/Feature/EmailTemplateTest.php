<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Mail\RegistrationOtpMail;
use App\Mail\ReminderMail;
use App\Models\ReminderLog;
use App\Models\Space;
use App\Models\User;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminder_mail_renders_arus_blue_theme_details_and_plain_text(): void
    {
        $mailable = new ReminderMail(
            userName: 'Gilang Pandu',
            subjectTitle: 'Tagihan Listrik PLN',
            messageText: 'Segera lakukan pembayaran sebelum tanggal jatuh tempo.',
            details: [
                'Tipe Pengingat' => 'Tagihan & Pembayaran',
                'Saluran' => 'Email & WhatsApp',
                'Nominal' => 'Rp 350.000',
            ],
            actionUrl: 'https://arus.example/dashboard',
            actionLabel: 'Catat Pembayaran di ARUS'
        );

        $mailable->assertSeeInHtml('#0B4A8B');
        $mailable->assertSeeInHtml('#EAF2F8');
        $mailable->assertSeeInHtml('#3B82F6');
        $mailable->assertSeeInHtml('Tagihan Listrik PLN');
        $mailable->assertSeeInHtml('Halo, Gilang Pandu');
        $mailable->assertSeeInHtml('Rp 350.000');
        $mailable->assertSeeInHtml('Catat Pembayaran di ARUS');
        $mailable->assertDontSeeInHtml('#1a3329');
        $mailable->assertDontSeeInHtml('#d1fae5');
        $mailable->assertDontSeeInHtml('#f7f6f2');
        $mailable->assertDontSeeInHtml('—');

        $mailable->assertSeeInText('Halo, Gilang Pandu');
        $mailable->assertSeeInText('Email & WhatsApp');
        $mailable->assertSeeInText('Rp 350.000');
        $mailable->assertSeeInText('Catat Pembayaran di ARUS: https://arus.example/dashboard');
        $mailable->assertDontSeeInText('&amp;');
        $mailable->assertDontSeeInText('—');
    }

    public function test_registration_otp_mail_renders_arus_blue_theme_and_otp_code(): void
    {
        $mailable = new RegistrationOtpMail(
            name: 'Budi Pratama',
            otpCode: '482913',
            expiresMinutes: 10
        );

        $mailable->assertSeeInHtml('#0B4A8B');
        $mailable->assertSeeInHtml('#EAF2F8');
        $mailable->assertSeeInHtml('Verifikasi Pendaftaran Akun');
        $mailable->assertSeeInHtml('Halo, Budi Pratama');
        $mailable->assertSeeInHtml('482913');
        $mailable->assertSeeInHtml('10 menit');
        $mailable->assertDontSeeInHtml('#234e38');
        $mailable->assertDontSeeInHtml('#f7f6f2');
        $mailable->assertDontSeeInHtml('#f1f4f1');
        $mailable->assertDontSeeInHtml('—');

        $mailable->assertSeeInText('Kode Verifikasi: 482913');
        $mailable->assertSeeInText('Berlaku selama 10 menit.');
        $mailable->assertDontSeeInText('—');
    }

    public function test_password_reset_otp_mail_renders_arus_blue_theme_and_security_notice(): void
    {
        $mailable = new PasswordResetOtpMail(
            name: 'Siti Rahma',
            otpCode: '917304',
            expiresMinutes: 10
        );

        $mailable->assertSeeInHtml('#0B4A8B');
        $mailable->assertSeeInHtml('#FFFBEB');
        $mailable->assertSeeInHtml('Permintaan Reset Kata Sandi');
        $mailable->assertSeeInHtml('Halo, Siti Rahma');
        $mailable->assertSeeInHtml('917304');
        $mailable->assertSeeInHtml('Perhatian Keamanan:');
        $mailable->assertDontSeeInHtml('#234e38');
        $mailable->assertDontSeeInHtml('#f7f6f2');
        $mailable->assertDontSeeInHtml('—');

        $mailable->assertSeeInText('Kode Reset Kata Sandi: 917304');
        $mailable->assertSeeInText('Perhatian Keamanan:');
        $mailable->assertDontSeeInText('—');
    }

    public function test_send_test_reminder_does_not_duplicate_user_greeting(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'name' => 'Gilang Pandu',
            'email' => 'gilang@example.com',
            'phone' => '081234567890',
        ]);

        $space = Space::create([
            'name' => 'Ruang Personal',
            'type' => 'personal',
            'owner_id' => $user->id,
            'timezone' => 'Asia/Jakarta',
        ]);

        app(ReminderService::class)->sendTestReminder($user, $space, 'both');

        Mail::assertSent(ReminderMail::class, function (ReminderMail $mail) {
            $renderedHtml = $mail->render();

            return str_starts_with($mail->messageText, 'Ini adalah pesan uji coba')
                && substr_count($renderedHtml, 'Halo') === 1
                && $mail->actionLabel === 'Buka Pengaturan Pengingat';
        });

        $waLog = ReminderLog::where('user_id', $user->id)
            ->where('channel', 'whatsapp')
            ->first();

        $this->assertNotNull($waLog);
        $this->assertSame(1, substr_count($waLog->content, 'Halo'));
    }
}
