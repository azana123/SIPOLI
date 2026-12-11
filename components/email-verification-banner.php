<?php
// Banner pengingat verifikasi email. Bersifat informatif: tidak pernah
// menghalangi login atau akses halaman.
if (!isset($_SESSION['user_id'])) {
    return;
}

require_once __DIR__ . '/../middleware/csrf.php';

$bannerSukses = flash_pull('verifikasi_sukses');
$bannerError  = flash_pull('verifikasi_error');

$bannerEmail         = null;
$bannerSudahVerifikasi = true;
try {
    $stmtBanner = QueryUserEmail::status([':id' => (int) $_SESSION['user_id']]);
    $rowBanner  = $stmtBanner->fetch();
    if ($rowBanner && !empty($rowBanner['email'])) {
        $bannerEmail           = (string) $rowBanner['email'];
        $bannerSudahVerifikasi = !empty($rowBanner['email_verified_at']);
    }
} catch (PDOException $e) {
    $bannerEmail = null;
}

$bannerPeringatan = $bannerEmail !== null && !$bannerSudahVerifikasi;

// Tetap tampilkan pesan flash (mis. "email sudah terverifikasi" atau
// "akun belum memiliki email") walau banner pengingat tidak diperlukan.
if (!$bannerPeringatan && $bannerSukses === null && $bannerError === null) {
    return;
}

$bannerPath = (string) ($_SERVER['REQUEST_URI'] ?? '');
if ($bannerPath === '' || $bannerPath[0] !== '/') {
    $bannerPath = url('index.php');
}
$bannerBase = rtrim((string) getenv('APP_BASE_URL'), '/');
if ($bannerBase !== '' && str_starts_with($bannerPath, $bannerBase)) {
    $bannerPath = substr($bannerPath, strlen($bannerBase)) ?: '/';
}
?>
<div class="pt-4">
    <div class="max-w-7xl mx-auto rounded-base border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <?php if ($bannerSukses): ?>
            <p class="font-medium"><?= e($bannerSukses) ?></p>
        <?php elseif ($bannerError): ?>
            <p class="font-medium"><?= e($bannerError) ?></p>
        <?php endif; ?>

        <?php if ($bannerPeringatan): ?>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between <?= ($bannerSukses || $bannerError) ? 'mt-2' : '' ?>">
                <p>
                    <i class="fas fa-envelope mr-1.5"></i>
                    <span class="text-xs">
                        Email <strong><?= e($bannerEmail) ?></strong> belum diverifikasi.
                        Login tetap bisa digunakan.
                    </span>
                </p>
                <form action="<?= e(url('auth/kirim-ulang-verifikasi.php')) ?>" method="post" class="shrink-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect" value="<?= e($bannerPath) ?>">
                    <button type="submit" class="text-xs font-bold text-amber-900 underline hover:no-underline">
                        Kirim ulang email verifikasi
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>