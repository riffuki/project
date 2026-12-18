<?php

namespace App\Services;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BrevoMailService
{
    /**
     * Mengirim kode OTP melalui Brevo Transactional Email API.
     *
     * Catatan: respons sukses berarti Brevo menerima permintaan pengiriman,
     * bukan jaminan email langsung masuk ke Inbox penerima.
     */
    public function sendOtp(string $recipient, string $otp, string $role): void
    {
        $apiKey = (string) config('services.brevo.api_key');
        $senderEmail = (string) config('services.brevo.sender_email');
        $senderName = (string) config('services.brevo.sender_name', 'Surplus Food System');

        if ($apiKey === '' || $senderEmail === '') {
            throw new RuntimeException(
                'Konfigurasi BREVO_API_KEY atau BREVO_SENDER_EMAIL belum diisi.'
            );
        }

        $safeOtp = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeRole = htmlspecialchars($role, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = <<<HTML
        <div style="font-family:Arial,sans-serif;max-width:520px;margin:24px auto;padding:28px;border:1px solid #e5e7eb;border-radius:12px;color:#1f2937;">
            <h2 style="margin-top:0;">Verifikasi Akun Surplus Food</h2>
            <p>Kode verifikasi untuk {$safeRole}:</p>
            <div style="font-size:34px;font-weight:700;letter-spacing:9px;color:#2563eb;padding:14px 0;">{$safeOtp}</div>
            <p>Kode ini berlaku selama <strong>5 menit</strong>.</p>
            <p>Jangan berikan kode ini kepada siapa pun, termasuk pihak yang mengaku sebagai administrator.</p>
            <hr style="border:0;border-top:1px solid #e5e7eb;margin:24px 0;">
            <small style="color:#6b7280;">Surplus Food Redistribution System</small>
        </div>
        HTML;

        $text = "Kode verifikasi {$role} Anda: {$otp}\n\n"
            . "Kode berlaku selama 5 menit. Jangan berikan kode ini kepada siapa pun.";

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'api-key' => $apiKey,
                ])
                ->timeout(20)
                ->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => [
                        'name' => $senderName,
                        'email' => $senderEmail,
                    ],
                    'to' => [
                        ['email' => $recipient],
                    ],
                    'subject' => 'Kode OTP - ' . $role,
                    'htmlContent' => $html,
                    'textContent' => $text,
                ]);
        } catch (\Throwable $exception) {
            throw new RuntimeException(
                'Tidak dapat terhubung ke layanan Brevo. Periksa koneksi internet server.',
                0,
                $exception
            );
        }

if (! $response->successful()) {

    Log::error('BREVO API RESPONSE DETAIL', [
        'http_status' => $response->status(),
        'response_body' => $response->body(),
    ]);

    throw new RuntimeException(
        'Brevo menolak permintaan pengiriman email (HTTP '.$response->status().').'
    );
}
    }

    /** Kirim tautan reset password melalui Brevo Transactional Email API. */
    public function sendPasswordResetLink(string $recipient, string $resetUrl, string $role): void
    {
        $apiKey = (string) config('services.brevo.api_key');
        $senderEmail = (string) config('services.brevo.sender_email');
        $senderName = (string) config('services.brevo.sender_name', 'Surplus Food System');

        if ($apiKey === '' || $senderEmail === '') {
            throw new RuntimeException('Konfigurasi Brevo belum lengkap.');
        }

        $safeRole = htmlspecialchars($role, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = <<<HTML
        <div style="font-family:Arial,sans-serif;max-width:560px;margin:24px auto;padding:28px;border:1px solid #e5e7eb;border-radius:12px;color:#1f2937;">
            <h2>Permintaan Atur Ulang Kata Sandi</h2>
            <p>Permintaan pengaturan ulang kata sandi untuk akun {$safeRole} diterima.</p>
            <p><a href="{$safeUrl}" style="display:inline-block;padding:12px 20px;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px;">Atur Ulang Kata Sandi</a></p>
            <p>Tautan berlaku selama 60 menit dan hanya dapat digunakan sekali. Jika Anda tidak meminta perubahan ini, abaikan email ini.</p>
            <small style="color:#6b7280;">Surplus Food Redistribution System</small>
        </div>
        HTML;
        $text = "Permintaan reset kata sandi {$role}. Buka tautan berikut (berlaku 60 menit):\n{$resetUrl}\n\nJika Anda tidak meminta reset, abaikan email ini.";

        try {
            $response = Http::acceptJson()->withHeaders(['api-key' => $apiKey])->timeout(20)
                ->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => ['name' => $senderName, 'email' => $senderEmail],
                    'to' => [['email' => $recipient]],
                    'subject' => 'Atur Ulang Kata Sandi - '.$role,
                    'htmlContent' => $html,
                    'textContent' => $text,
                ]);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Tidak dapat terhubung ke layanan Brevo.', 0, $exception);
        }

        if (! $response->successful()) {
            Log::error('BREVO PASSWORD RESET RESPONSE', [
                'http_status' => $response->status(),
                'response_body' => $response->body(),
            ]);
            throw new RuntimeException('Brevo menolak permintaan email reset password (HTTP '.$response->status().').');
        }
    }

}
