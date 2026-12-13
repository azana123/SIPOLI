<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/check-role.php';
check_role('admin');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$page_title = "Konfirmasi H-1";
$app_name   = "SIPOLI";

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

try {
    $todayDb = QueryAdminKonfirmasi::todayDb() ?: date('Y-m-d');
} catch (PDOException $e) {
    $todayDb = date('Y-m-d');
}

$besokDb = date('Y-m-d', strtotime($todayDb . ' +1 day'));

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$filterTglKunjungan = trim($_GET['tanggal_kunjungan'] ?? $besokDb);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTglKunjungan)) {
    $filterTglKunjungan = $besokDb;
}
$filterPoli   = is_string($_GET['poli_id'] ?? null) ? trim($_GET['poli_id']) : '';
$poliId       = ($filterPoli !== '' && ctype_digit($filterPoli)) ? (int) $filterPoli : null;
$search       = trim($_GET['q'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');
$catatId      = isset($_GET['catat_id']) && ctype_digit((string) $_GET['catat_id']) ? (int) $_GET['catat_id'] : null;

$statTotal      = 0;
$statMenunggu   = 0;
$statHadir      = 0;
$statBatal      = 0;
$listKonfirmasi = [];
$listPoli       = [];
$modalReservasi = null;
$errorDb        = false;

try {
    $listPoli = QueryAdminKonfirmasi::poliList();

    $stmtSt = QueryAdminKonfirmasi::st($filterTglKunjungan, $poliId);
    $stData = $stmtSt->fetch();

    $statTotal    = (int) ($stData['total'] ?? 0);
    $statMenunggu = (int) ($stData['menunggu'] ?? 0);
    $statHadir    = (int) ($stData['hadir'] ?? 0);
    $statBatal    = (int) ($stData['batal'] ?? 0);

    $listKonfirmasi = QueryAdminKonfirmasi::daftar($filterTglKunjungan, $search, $filterStatus, $poliId);

    if ($catatId !== null) {
        $stmtM = QueryAdminKonfirmasi::m($catatId);
        $modalReservasi = $stmtM->fetch();
    }

} catch (PDOException $e) {
    $errorDb = true;
    error_log('[konfirmasi-admin] ' . $e->getMessage());
}

$labelPoliAktif = 'Semua poli';
if ($poliId !== null) {
    $labelPoliAktif = 'Poli dipilih';
    foreach ($listPoli as $p) {
        if ((int) $p['id'] === $poliId) {
            $labelPoliAktif = $p['nama'];
            break;
        }
    }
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
                <?php if ($flashSuccess): ?>
                    <div class="mb-4 p-4 text-sm text-emerald-800 bg-emerald-100 border border-emerald-300 rounded-base" role="alert"><?= e($flashSuccess) ?></div>
                <?php endif; ?>
                <?php if ($flashError): ?>
                    <div class="mb-4 p-4 text-sm text-red-800 bg-red-100 border border-red-300 rounded-base" role="alert"><?= e($flashError) ?></div>
                <?php endif; ?>
                <?php if ($errorDb): ?>
                    <div class="mb-4 p-4 text-sm text-red-800 bg-red-100 border border-red-300 rounded-base" role="alert">Data konfirmasi belum dapat dimuat saat ini. Silakan muat ulang halaman.</div>
                <?php endif; ?>

                <!-- Banner Informasi Tanggal -->
                <div class="bg-white border border-gray-200 rounded-base p-5 flex flex-col md:flex-row items-center md:justify-between shadow-sm mb-6 gap-4">
                    <div class="flex items-center gap-4 w-full md:w-auto">
                        <div class="w-10 h-10 bg-primary-50 border border-primary-100 text-primary-600 rounded-base flex items-center justify-center shrink-0">
                            <i class="fas fa-calendar-check text-lg"></i>
                        </div>
                        <div>
                            <p class="text-xs text-gray-500 mb-0.5">Hari konfirmasi</p>
                            <p class="font-bold text-gray-900 text-sm"><?= e(date('d M Y', strtotime($todayDb))) ?></p>
                        </div>
                        <div class="text-gray-400 px-2 md:px-4"><i class="fas fa-arrow-right text-xs"></i></div>
                        <div>
                            <p class="text-xs text-gray-500 mb-0.5">Tanggal kunjungan</p>
                            <p class="font-bold text-gray-900 text-sm"><?= e(date('d M Y', strtotime($filterTglKunjungan))) ?></p>
                        </div>
                    </div>
                    <div class="w-full md:w-auto flex justify-start md:justify-end">
                        <span class="bg-primary-50 text-primary-700 border border-primary-100 text-xs font-semibold px-3 py-1.5 rounded-base">
                            <?= e($labelPoliAktif) ?> &middot; <?= e($statTotal) ?> pasien
                        </span>
                    </div>
                </div>

                <!-- Ringkasan Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white p-5 border border-gray-200 rounded-base shadow-sm">
                        <div class="flex justify-between items-start mb-1">
                            <p class="text-sm font-semibold text-gray-600">Total reservasi</p>
                            <i class="fas fa-user-friends text-gray-400"></i>
                        </div>
                        <h3 class="text-3xl font-bold text-gray-900 mb-1"><?= e($statTotal) ?></h3>
                        <p class="text-xs text-gray-500">Reservasi aktif pada filter ini</p>
                    </div>
                    <div class="bg-yellow-50/80 p-5 border border-yellow-300 rounded-base shadow-sm">
                        <div class="flex justify-between items-start mb-1">
                            <p class="text-sm font-semibold text-yellow-900">Menunggu respons</p>
                            <i class="fas fa-clock text-yellow-700"></i>
                        </div>
                        <h3 class="text-3xl font-bold text-yellow-800 mb-1"><?= e($statMenunggu) ?></h3>
                        <p class="text-xs text-yellow-800">Belum mengonfirmasi kehadiran</p>
                    </div>
                    <div class="bg-emerald-50/70 p-5 border border-emerald-200 rounded-base shadow-sm">
                        <div class="flex justify-between items-start mb-1">
                            <p class="text-sm font-semibold text-emerald-900">Konfirmasi hadir</p>
                            <i class="fas fa-check-circle text-emerald-700"></i>
                        </div>
                        <h3 class="text-3xl font-bold text-emerald-800 mb-1"><?= e($statHadir) ?></h3>
                        <p class="text-xs text-emerald-800">Siap hadir sesuai jadwal</p>
                    </div>
                    <div class="bg-white p-5 border border-gray-200 rounded-base shadow-sm">
                        <div class="flex justify-between items-start mb-1">
                            <p class="text-sm font-semibold text-gray-600">Batal / Tidak hadir</p>
                            <i class="fas fa-times-circle text-gray-400"></i>
                        </div>
                        <h3 class="text-3xl font-bold text-gray-900 mb-1"><?= e($statBatal) ?></h3>
                        <p class="text-xs text-gray-500">Berhalangan hadir</p>
                    </div>
                </div>

                <!-- Main Data Table Section -->
                <div class="bg-white p-6 border border-gray-200 rounded-base shadow-sm mb-6">
                    <div class="flex flex-col md:flex-row justify-between md:items-center mb-6 gap-2">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Daftar konfirmasi H-1</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Hubungi pasien melalui WhatsApp, lalu catat konfirmasi kehadirannya</p>
                        </div>
                    </div>

                    <!-- Filter GET -->
                    <form method="GET" action="konfirmasi.php" class="grid grid-cols-1 md:grid-cols-12 gap-3 mb-6 items-end">
                        <div class="flex flex-col md:col-span-3">
                            <label class="text-xs font-medium text-gray-500 mb-1">Pencarian pasien</label>
                            <input type="text" name="q" value="<?= e($search) ?>" class="block w-full px-3 py-2.5 text-sm text-gray-900 border border-gray-300 rounded-base bg-white" placeholder="Cari nama, NIM/NIP, atau nomor reservasi">
                        </div>
                        <div class="flex flex-col md:col-span-3">
                            <label for="filter-poli" class="text-xs font-medium text-gray-500 mb-1">Poli</label>
                            <select id="filter-poli" name="poli_id" onchange="this.form.submit()" class="block w-full border border-gray-300 text-gray-900 text-sm rounded-base bg-white p-2.5">
                                <option value="">Semua poli</option>
                                <?php foreach ($listPoli as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>" <?= $poliId === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex flex-col md:col-span-2">
                            <label class="text-xs font-medium text-gray-500 mb-1">Tanggal kunjungan</label>
                            <input type="date" name="tanggal_kunjungan" value="<?= e($filterTglKunjungan) ?>" onchange="this.form.submit()" class="block w-full border border-gray-300 text-gray-900 text-sm rounded-base bg-white px-3 py-2.5">
                        </div>
                        <div class="flex flex-col md:col-span-2">
                            <label class="text-xs font-medium text-gray-500 mb-1">Status Konfirmasi</label>
                            <select name="status" onchange="this.form.submit()" class="border border-gray-300 text-gray-900 text-sm rounded-base bg-white p-2.5">
                                <option value="">Semua status aktif</option>
                                <option value="menunggu" <?= $filterStatus === 'menunggu' ? 'selected' : '' ?>>Menunggu Respons</option>
                                <option value="dikonfirmasi" <?= $filterStatus === 'dikonfirmasi' ? 'selected' : '' ?>>Terkonfirmasi Hadir</option>
                                <option value="dibatalkan" <?= $filterStatus === 'dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                                <option value="tidak_hadir" <?= $filterStatus === 'tidak_hadir' ? 'selected' : '' ?>>Tidak Hadir</option>
                            </select>
                        </div>
                        <div class="flex flex-col md:col-span-2 items-end justify-end">
                            <a href="konfirmasi.php" class="text-xs text-primary-600 font-semibold hover:underline py-2.5 whitespace-nowrap">Reset filter</a>
                        </div>
                    </form>

                    <!-- Table -->
                    <div class="overflow-x-auto max-h-[650px] overflow-y-auto">
                        <table class="w-full text-sm text-left text-gray-600">
                            <thead class="sticky top-0 z-10 text-xs text-gray-500 uppercase bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th scope="col" class="px-4 py-3.5 font-semibold">Pasien / Kontak</th>
                                    <th scope="col" class="px-4 py-3.5 font-semibold">Jadwal / Poli &amp; Dokter</th>
                                    <th scope="col" class="px-4 py-3.5 font-semibold">Status Konfirmasi</th>
                                    <th scope="col" class="px-4 py-3.5 font-semibold">Waktu Pengingat</th>
                                    <th scope="col" class="px-4 py-3.5 font-semibold text-right">Tindakan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (empty($listKonfirmasi)): ?>
                                    <tr>
                                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">Tidak ada reservasi yang perlu dikonfirmasi pada tanggal dan poli ini.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($listKonfirmasi as $row): ?>
                                        <tr class="hover:bg-gray-50/60 transition-colors">
                                            <td class="px-4 py-4 align-top">
                                                <div class="font-bold text-gray-900 text-sm mb-0.5"><?= e($row['nama_pasien']) ?></div>
                                                <div class="text-xs text-gray-500 mb-0.5">NIM/NIP &middot; <?= e($row['nim_nip']) ?></div>
                                                <div class="text-xs text-gray-500"><?= e($row['no_hp'] ?? 'Nomor HP belum diisi') ?></div>
                                            </td>
                                            <td class="px-4 py-4 align-top">
                                                <div class="font-semibold text-gray-900 text-xs mb-1">
                                                    <?= e(date('d M Y', strtotime($row['tanggal_kunjungan']))) ?> &middot; <?= e(str_replace(':', '.', substr($row['jam_mulai'], 0, 5))) ?>–<?= e(str_replace(':', '.', substr($row['jam_selesai'], 0, 5))) ?> WIB
                                                </div>
                                                <div class="text-xs text-gray-500 mb-0.5">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-base bg-primary-50 text-primary-700 border border-primary-100 font-semibold"><?= e($row['nama_poli']) ?></span>
                                                </div>
                                                <div class="text-xs text-gray-500"><?= e($row['nama_dokter'] ?? 'Dokter belum ditentukan') ?></div>
                                            </td>
                                            <td class="px-4 py-4 align-top">
                                                <?php if ($row['status'] === 'menunggu'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 mb-1 text-yellow-900 text-xs font-semibold rounded-base bg-yellow-100">Menunggu Respons</span>
                                                <?php elseif ($row['status'] === 'dikonfirmasi'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 mb-1 text-emerald-700 text-xs font-semibold rounded-base bg-emerald-50 border border-emerald-200">Terkonfirmasi Hadir</span>
                                                <?php elseif ($row['status'] === 'tidak_hadir'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 mb-1 text-red-700 text-xs font-semibold rounded-base bg-red-100">Tidak Hadir</span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 mb-1 text-red-700 text-xs font-semibold rounded-base bg-red-100">Dibatalkan</span>
                                                <?php endif; ?>
                                                <div class="text-xs text-gray-400">Tiket: <?= e($row['no_reservasi']) ?></div>
                                            </td>
                                            <td class="px-4 py-4 align-top text-xs text-gray-500">
                                                <?= !empty($row['konfirmasi_diminta_at']) ? e(date('d M Y, H.i', strtotime($row['konfirmasi_diminta_at']))) . ' WIB' : 'Pengingat belum dikirim' ?>
                                            </td>
                                            <td class="px-4 py-4 align-top text-right">
                                                <a href="konfirmasi.php?<?= http_build_query(['tanggal_kunjungan' => $filterTglKunjungan, 'catat_id' => (int) $row['reservasi_id']]) ?>" class="inline-flex items-center px-3.5 py-1.5 text-primary-700 bg-primary-50 border border-primary-100 hover:bg-primary-100 text-xs font-semibold rounded-base transition-colors">
                                                    Catat Respons
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <?php require_once __DIR__ . '/components/catat-respon.php'; ?>

    <script src="./../assets/js/app.js"></script>
    <script src="./../node_modules/flowbite/dist/flowbite.min.js"></script>
    <script src="./../assets/js/flowbite-init.js"></script>
</body>

</html>