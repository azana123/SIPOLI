<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/csrf.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$fallback = match ((string) ($_SESSION['role'] ?? '')) {
    'admin'  => 'admin/dashboard.php',
    'dokter' => 'dokter/dashboard.php',
    'pasien' => 'index.php',
    default  => 'auth/login.php',
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($fallback);
}

$tujuan = (static function () use ($fallback): string {
    $r = trim((string) ($_POST['redirect'] ?? ''));
    $r = str_replace('\\', '/', $r);

    if ($r === '' || $r[0] !== '/' || str_starts_with($r, '//')) {
        return $fallback;
    }

    $base = rtrim((string) getenv('APP_BASE_URL'), '/');
    if ($base !== '' && str_starts_with($r, $base)) {
        $r = substr($r, strlen($base));
    }

    $r = ltrim($r, '/');
    if ($r === '' || str_contains($r, '..') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $r)) {
        return $fallback;
    }

    return $r;
})();

if (!isset($_SESSION['user_id'])) {
    redirect('auth/login.php');
}

csrf_verify();

$userId = (int) $_SESSION['user_id'];

if (!EmailTokenService::bolehKirimUlang($userId, EmailTokenService::VERIFIKASI_EMAIL, 300)) {
    $_SESSION['verifikasi_error'] = 'Email verifikasi baru saja dikirim. Tunggu sekitar 5 menit sebelum mengirim ulang.';
    redirect($tujuan);
}

try {
    $stmt = QueryUserEmail::status([':id' => $userId]);
    $user = $stmt->fetch();

    if (!$user || empty($user['email'])) {
        $_SESSION['verifikasi_error'] = 'Akun ini belum memiliki email. Hubungi admin untuk melengkapinya.';
        redirect($tujuan);
    }

    if (!empty($user['email_verified_at'])) {
        $_SESSION['verifikasi_sukses'] = 'Email akun sudah terverifikasi.';
        redirect($tujuan);
    }

    $token = EmailTokenService::issue(
        $userId,
        EmailTokenService::VERIFIKASI_EMAIL,
        24 * 3600,
        (string) $user['email']
    );

    MailService::kirimVerifikasiEmail(
        (string) $user['email'],
        (string) ($_SESSION['username'] ?? ''),
        app_url('auth/verifikasi-email.php?token=' . rawurlencode($token))
    );

    $_SESSION['verifikasi_sukses'] = 'Email verifikasi baru sudah dikirim ke ' . $user['email'] . '.';
} catch (Throwable $e) {
    error_log('[kirim-ulang-verifikasi] ' . $e->getMessage());
    $_SESSION['verifikasi_error'] = 'Gagal mengirim email verifikasi. Coba lagi beberapa saat atau hubungi admin.';
}

redirect($tujuan);
