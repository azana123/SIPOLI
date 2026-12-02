<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$token  = trim((string) ($_GET['token'] ?? ''));
$sukses = false;
$pesan  = 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.';

if ($token !== '') {
    try {
        $pdo->beginTransaction();

        $data = EmailTokenService::consume($token, EmailTokenService::VERIFIKASI_EMAIL);
        if ($data !== null) {
            $stmtStatus = QueryUserEmail::status([':id' => $data['user_id']]);
            $user       = $stmtStatus->fetch();
            $emailSama  = $user
                && !empty($user['email'])
                && $data['email'] !== null
                && strcasecmp((string) $user['email'], (string) $data['email']) === 0;

            if ($emailSama) {
                $stmt = QueryUserEmail::tandaiTerverifikasi([
                    ':id'    => $data['user_id'],
                    ':email' => $data['email'],
                ]);
                $sukses = $stmt->fetchColumn() !== false;
            }
        }

        if ($sukses) {
            $pdo->commit();
            $pesan = 'Email berhasil diverifikasi. Terima kasih.';
        } else {
            $pdo->rollBack();
            if ($data !== null) {
                $pesan = 'Email akun sudah berubah. Minta admin memperbarui atau kirim ulang verifikasi.';
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[verifikasi-email] ' . $e->getMessage());
        $pesan = 'Terjadi kesalahan pada sistem. Silakan coba kembali.';
    }
}

$login = isset($_SESSION['user_id'], $_SESSION['role']);
$tujuan = $login ? url('index.php') : url('auth/login.php');
$labelTujuan = $login ? 'Lanjut ke akun' : 'Ke halaman login';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Email SIPOLI</title>
    <link rel="stylesheet" href="./../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.1.0/css/all.css" integrity="sha512-ajhUYg8JAATDFejqbeN7KbF2zyPbbqz04dgOLyGcYEk/MJD3V+HJhJLKvJ2VVlqrr4PwHeGTTWxbI+8teA7snw==" crossorigin="anonymous" referrerpolicy="no-referrer">
</head>

<body>
    <div class="min-h-screen bg-page flex items-center justify-center px-5">
        <div class="w-full max-w-md bg-white border border-gray-100 shadow-sm rounded p-7 text-center">
            <div class="w-16 h-16 rounded-full mx-auto flex items-center justify-center mb-4 <?= $sukses ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' ?>">
                <i class="fas <?= $sukses ? 'fa-check' : 'fa-times' ?> text-2xl"></i>
            </div>
            <h1 class="text-xl font-bold text-gray-900 mb-2">
                <?= $sukses ? 'Email Terverifikasi' : 'Verifikasi Gagal' ?>
            </h1>
            <p class="text-sm text-gray-600 mb-6"><?= e($pesan) ?></p>
            <a href="<?= e($tujuan) ?>" class="inline-block bg-primary hover:bg-primary-600 text-page text-sm font-bold px-5 py-2.5 rounded">
                <?= e($labelTujuan) ?>
            </a>
        </div>
    </div>
</body>

</html>
