<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/csrf.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('auth/forgot-password.php');
}

csrf_verify();

const PESAN_LUPA_PASSWORD = 'Jika email tersebut terdaftar, tautan reset password sudah dikirim. Cek kotak masuk atau folder spam.';

$email = strtolower(trim((string) ($_POST['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    $_SESSION['error'] = 'Format email tidak valid.';
    $_SESSION['old']   = ['email' => $email];
    redirect('auth/forgot-password.php');
}

try {
    $stmt = QueryUserEmail::aktifByEmail([':email' => $email]);
    $user = $stmt->fetch();

    if ($user && EmailTokenService::bolehKirimUlang((int) $user['id'], EmailTokenService::RESET_PASSWORD, 300)) {
        $token = EmailTokenService::issue(
            (int) $user['id'],
            EmailTokenService::RESET_PASSWORD,
            60 * 60,
            (string) $user['email']
        );

        try {
            MailService::kirimResetPassword(
                (string) $user['email'],
                app_url('auth/reset-password.php?token=' . rawurlencode($token))
            );
        } catch (Throwable $e) {
            error_log('[forgot-password-email] ' . $e->getMessage());
        }
    }

    $_SESSION['success'] = PESAN_LUPA_PASSWORD;
    redirect('auth/forgot-password.php');
} catch (Throwable $e) {
    error_log('[forgot-password] ' . $e->getMessage());
    $_SESSION['error'] = 'Terjadi kesalahan pada sistem. Silakan coba kembali.';
    redirect('auth/forgot-password.php');
}
