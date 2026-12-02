<?php
declare(strict_types=1);

/**
 * Pengiriman email transaksional lewat PHPMailer + SMTP.
 *
 * Konfigurasi diambil dari environment:
 * MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_ENCRYPTION,
 * MAIL_FROM_ADDRESS, MAIL_FROM_NAME, MAIL_DEBUG.
 */
final class MailService
{
    public static function kirimVerifikasiEmail(string $to, string $nama, string $link): void
    {
        $sapaan = $nama !== '' ? 'Halo ' . self::esc($nama) . ',' : 'Halo,';
        $isi    = '<p style="margin:0 0 12px;">' . $sapaan . '</p>'
            . '<p style="margin:0 0 12px;">Terima kasih sudah mendaftar di SIPOLI. '
            . 'Klik tombol di bawah untuk memverifikasi alamat email Anda.</p>'
            . '<p style="margin:0 0 12px;color:#6b7280;font-size:13px;">Tautan ini berlaku selama 24 jam '
            . 'dan hanya dapat digunakan satu kali.</p>';

        self::kirim(
            $to,
            'Verifikasi Email SIPOLI',
            self::layout('Verifikasi Email', $isi, 'Verifikasi Email', $link),
            'Verifikasi email SIPOLI: ' . $link
        );
    }

    public static function kirimResetPassword(string $to, string $link): void
    {
        $isi = '<p style="margin:0 0 12px;">Halo,</p>'
            . '<p style="margin:0 0 12px;">Kami menerima permintaan untuk mengatur ulang password akun SIPOLI Anda. '
            . 'Klik tombol di bawah untuk membuat password baru.</p>'
            . '<p style="margin:0 0 12px;color:#6b7280;font-size:13px;">Tautan ini berlaku selama 60 menit '
            . 'dan hanya dapat digunakan satu kali. Jika Anda tidak meminta reset password, abaikan email ini.</p>';

        self::kirim(
            $to,
            'Reset Password SIPOLI',
            self::layout('Reset Password', $isi, 'Buat Password Baru', $link),
            'Reset password SIPOLI: ' . $link
        );
    }

    private static function kirim(string $to, string $subject, string $html, string $alt): void
    {
        $host = trim((string) getenv('MAIL_HOST'));
        if ($host === '') {
            throw new RuntimeException('MAIL_HOST belum diatur. Email tidak dapat dikirim.');
        }

        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('PHPMailer belum terpasang. Jalankan composer install.');
        }
        require_once $autoload;

        $username   = (string) getenv('MAIL_USERNAME');
        $password   = (string) getenv('MAIL_PASSWORD');
        $port       = (int) (getenv('MAIL_PORT') ?: 587);
        $encryption = strtolower(trim((string) getenv('MAIL_ENCRYPTION')));
        $from       = trim((string) getenv('MAIL_FROM_ADDRESS'));
        $fromName   = trim((string) getenv('MAIL_FROM_NAME'));

        if ($from === '') {
            $from = $username !== '' ? $username : 'no-reply@localhost';
        }
        if ($fromName === '') {
            $fromName = 'SIPOLI';
        }

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host    = $host;
        $mail->Port    = $port > 0 ? $port : 587;
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';
        $mail->SMTPDebug = (int) (getenv('MAIL_DEBUG') ?: 0);

        if ($username !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
        }

        if ($encryption === 'ssl' || $encryption === 'smtps') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'none' || $encryption === '') {
            $mail->SMTPSecure  = '';
            $mail->SMTPAutoTLS = false;
        } else {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        try {
            $mail->setFrom($from, $fromName);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $alt;
            $mail->send();
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal mengirim email: ' . $e->getMessage(), 0, $e);
        }
    }

    private static function layout(string $judul, string $isi, string $teksTombol, string $link): string
    {
        $judulSafe = self::esc($judul);
        $linkSafe  = self::esc($link);
        $tombol    = self::esc($teksTombol);

        return '<!doctype html><html lang="id"><body style="margin:0;padding:24px;background:#f3f4f6;'
            . 'font-family:Arial,Helvetica,sans-serif;color:#111827;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;'
            . 'background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;">'
            . '<tr><td style="padding:28px 32px;">'
            . '<p style="margin:0 0 20px;font-size:18px;font-weight:bold;color:#0f766e;">SIPOLI</p>'
            . '<h1 style="margin:0 0 16px;font-size:20px;line-height:1.35;color:#111827;">' . $judulSafe . '</h1>'
            . $isi
            . '<p style="margin:24px 0 20px;">'
            . '<a href="' . $linkSafe . '" style="display:inline-block;padding:12px 20px;background:#0f766e;color:#ffffff;'
            . 'text-decoration:none;border-radius:8px;font-weight:bold;">' . $tombol . '</a>'
            . '</p>'
            . '<p style="margin:0 0 8px;color:#6b7280;font-size:13px;">Jika tombol tidak berfungsi, salin tautan berikut:</p>'
            . '<p style="margin:0;word-break:break-all;font-size:13px;"><a href="' . $linkSafe . '" '
            . 'style="color:#0f766e;">' . $linkSafe . '</a></p>'
            . '</td></tr></table>'
            . '<p style="max-width:560px;margin:16px auto 0;color:#9ca3af;font-size:12px;text-align:center;">'
            . 'Email ini dikirim otomatis oleh SIPOLI. Jangan membalas email ini.</p>'
            . '</body></html>';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
