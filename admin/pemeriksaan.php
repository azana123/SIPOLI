<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/check-role.php';
check_role('admin');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$page_title = "Pemeriksaan";
$app_name   = "SIPOLI";

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

$antreanRows = [];
$errorDb     = false;

try {
    $antreanRows = QueryAdminPemeriksaan::daftar();
} catch (PDOException $e) {
    $errorDb = true;
    error_log('[admin-pemeriksaan] ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> | <?= e($app_name) ?></title>
    <link rel="stylesheet" href="./../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>

<body class="bg-page text-gray-800 antialiased">
    <div class="grid md:grid-cols-[16rem_minmax(0,1fr)] min-h-screen">
        <?php require_once __DIR__ . "/components/sidebar.php" ?>

        <div class="flex min-w-0 flex-col w-full">
            <?php require_once __DIR__ . "/components/navbar.php" ?>

            <main class="flex-1 min-w-0 bg-page p-6 md:p-8">
                <?php if ($errorDb): ?>
                    <div class="mb-4 p-4 text-sm text-red-800 bg-red-100 border border-red-300 rounded-base">
                        Daftar antrean belum dapat dimuat saat ini. Silakan muat ulang halaman.
                    </div>
                <?php endif; ?>

                <div class="mb-6">
                    <h1 class="text-2xl font-bold text-gray-900">Pemeriksaan Poli Umum</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Pasien walk-in yang belum ditangani dokter. Periksa dan catat hasilnya langsung dari akun ini.
                    </p>
                </div>

                <div class="bg-white border border-gray-200 rounded-base shadow-sm">
                    <div class="p-5 border-b border-gray-100 flex items-center justify-between">
                        <h2 class="font-bold text-gray-900">Antrean hari ini</h2>
                        <span class="text-xs font-semibold px-3 py-1.5 rounded-base bg-primary-50 text-primary-700">
                            <?= count($antreanRows) ?> pasien
                        </span>
                    </div>

                    <?php if (!$antreanRows): ?>
                        <div class="p-8 text-center text-sm text-gray-500">
                            Belum ada pasien Poli Umum yang menunggu pemeriksaan.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left text-gray-600">
                                <thead class="text-xs text-gray-500 bg-gray-50 border-b border-gray-200 uppercase">
                                    <tr>
                                        <th class="px-5 py-3">Antrean</th>
                                        <th class="px-5 py-3">Pasien</th>
                                        <th class="px-5 py-3">Poli</th>
                                        <th class="px-5 py-3">Waktu daftar</th>
                                        <th class="px-5 py-3">Status</th>
                                        <th class="px-5 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <?php foreach ($antreanRows as $row): ?>
                                        <?php
                                        $labelCiv = $row['status_civitas'] === 'mahasiswa' ? 'NIM' : 'NIP';
                                        $statusTeks = $row['status'] === 'diperiksa' ? 'Sedang diperiksa' : 'Menunggu';
                                        $statusKelas = $row['status'] === 'diperiksa'
                                            ? 'text-blue-700 bg-blue-50'
                                            : 'text-amber-700 bg-amber-50';
                                        ?>
                                        <tr>
                                            <td class="px-5 py-3 font-bold text-gray-900">#<?= (int) $row['no_antrean'] ?></td>
                                            <td class="px-5 py-3">
                                                <p class="font-semibold text-gray-900"><?= e($row['nama_pasien']) ?></p>
                                                <p class="text-xs text-gray-500"><?= e($labelCiv) ?> <?= e($row['nim_nip']) ?></p>
                                            </td>
                                            <td class="px-5 py-3"><?= e($row['nama_poli']) ?></td>
                                            <td class="px-5 py-3">
                                                <?= $row['jam_mulai']
                                                    ? e(substr((string) $row['jam_mulai'], 0, 5)) . ' WIB'
                                                    : e(date('H.i', strtotime((string) $row['waktu_daftar']))) . ' WIB' ?>
                                            </td>
                                            <td class="px-5 py-3">
                                                <span class="text-xs font-semibold px-2.5 py-1 rounded-base <?= $statusKelas ?>">
                                                    <?= e($statusTeks) ?>
                                                </span>
                                            </td>
                                            <td class="px-5 py-3 text-right">
                                                <a href="?periksa_antrean_id=<?= (int) $row['antrean_id'] ?>"
                                                   class="inline-flex items-center px-3 py-2 text-xs font-bold text-white bg-primary hover:bg-primary-700 rounded-base transition-colors">
                                                    <i class="fas fa-stethoscope mr-2"></i> Periksa
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <?php
    $modePelayan         = 'admin';
    $endpointPemeriksaan = '/api/admin/pemeriksaan.php';
    $redirectBackPeriksa = 'pemeriksaan.php';
    require __DIR__ . '/../dokter/components/form/form-pemeriksaan-umum.php';
    ?>
</body>

</html>
