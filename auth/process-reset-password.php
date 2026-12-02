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

$token    = trim((string) ($_POST['token'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
$confirm  = (string) ($_POST['confirm_password'] ?? '');

$kembaliKeForm = static function (string $pesan) use ($token): void {
    $_SESSION['error'] = $pesan;
    redirect('auth/reset-password.php?token=' . rawurlencode($token));
};

$errors = [];
if (strlen($password) < 8) {
    $errors[] = 'Password minimal 8 karakter.';
}
if (strlen($password) > 72) {
    $errors[] = 'Password maksimal 72 karakter.';
}
if ($password !== $confirm) {
    $errors[] = 'Konfirmasi password tidak sama.';
}
if ($token === '') {
    $errors[] = 'Tautan reset password tidak valid.';
}

if ($errors) {
    if ($token === '') {
        $_SESSION['error'] = implode("\n", $errors);
        redirect('auth/forgot-password.php');
    }
    $kembaliKeForm(implode("\n", $errors));
}

try {
    $pdo->beginTransaction();

    $data = EmailTokenService::consume($token, EmailTokenService::RESET_PASSWORD);
    if ($data === null) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Tautan reset password tidak valid atau sudah kedaluwarsa. Minta tautan baru.';
        redirect('auth/forgot-password.php');
    }

    $stmtStatus = QueryUserEmail::status([':id' => $data['user_id']]);
    $user       = $stmtStatus->fetch();
    $emailSama  = $user
        && !empty($user['email'])
        && ($data['email'] === null || strcasecmp((string) $user['email'], (string) $data['email']) === 0);

    if (!$emailSama) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Email akun sudah berubah. Minta tautan reset password baru.';
        redirect('auth/forgot-password.php');
    }

    QueryUserEmail::aturUlangPassword([
        ':hash' => password_hash($password, PASSWORD_DEFAULT),
        ':id'   => $data['user_id'],
    ]);

    $pdo->commit();

    if ((int) ($_SESSION['user_id'] ?? 0) === (int) $data['user_id']) {
        unset($_SESSION['csrf_token']);
    }

    $_SESSION['success'] = 'Password berhasil diubah. Silakan login dengan password baru.';
    redirect('auth/login.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[reset-password] ' . $e->getMessage());
    $_SESSION['error'] = 'Terjadi kesalahan pada sistem. Silakan coba kembali.';
    redirect('auth/forgot-password.php');
}
