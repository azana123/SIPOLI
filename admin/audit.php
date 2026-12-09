<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/check-role.php';
check_role('admin');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

$page_title = "Audit Log";
$app_name   = "SIPOLI";

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}

$zonaWib = new DateTimeZone('Asia/Jakarta');
$hariIni = new DateTimeImmutable('now', $zonaWib);
$preset  = trim((string) ($_GET['preset'] ?? ''));

$validTanggal = static function (string $v): bool {
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
};

$dari   = trim((string) ($_GET['dari'] ?? ''));
$sampai = trim((string) ($_GET['sampai'] ?? ''));

if (!$validTanggal($dari) || !$validTanggal($sampai)) {
    switch ($preset) {
        case 'hari_ini':
            $dari = $sampai = $hariIni->format('Y-m-d');
            break;
        case '7':
            $dari   = $hariIni->modify('-6 days')->format('Y-m-d');
            $sampai = $hariIni->format('Y-m-d');
            break;
        case 'bulan_ini':
            $dari   = $hariIni->modify('first day of this month')->format('Y-m-d');
            $sampai = $hariIni->format('Y-m-d');
            break;
        case 'bulan_lalu':
            $dari   = $hariIni->modify('first day of last month')->format('Y-m-d');
            $sampai = $hariIni->modify('last day of last month')->format('Y-m-d');
            break;
        case '30':
        default:
            $dari   = $hariIni->modify('-29 days')->format('Y-m-d');
            $sampai = $hariIni->format('Y-m-d');
            break;
    }
}

if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$filterTabel = trim((string) ($_GET['tabel'] ?? ''));
$filterAksi  = trim((string) ($_GET['aksi'] ?? ''));

$listTabel = [];
$listAksi  = [];
$rows      = [];
$total     = 0;
$errorDb   = false;

try {
    $listTabel = QueryAdminAudit::tabelList();
    $listAksi  = QueryAdminAudit::aksiList();

    if (!in_array($filterTabel, $listTabel, true)) {
        $filterTabel = '';
    }
    if (!in_array($filterAksi, $listAksi, true)) {
        $filterAksi = '';
    }

    $hasil = QueryAdminAudit::daftar([
        'dari'   => $dari,
        'sampai' => $sampai,
        'tabel'  => $filterTabel,
        'aksi'   => $filterAksi,
        'limit'  => 200,
    ]);
    $rows  = $hasil['rows'];
    $total = $hasil['total'];
} catch (PDOException $e) {
    $errorDb = true;
    error_log('[audit-read] ' . $e->getMessage());
}

$queryCetak = http_build_query(array_filter([
    'dari'   => $dari,
    'sampai' => $sampai,
    'tabel'  => $filterTabel,
    'aksi'   => $filterAksi,
], static fn ($v) => $v !== ''));

$presetAktif = static function (string $nama) use ($preset): string {
    return $preset === $nama ? 'bg-primary text-white border-primary' : 'bg-white text-primary-700 border-primary-100 hover:bg-primary-50';
};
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
                <div class="bg-white block p-6 border border-gray-200 rounded-base shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 mb-6 pb-4 border-b border-gray-100">
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Jejak audit sistem</h3>
                            <p class="text-sm text-gray-500 mt-0.5">Perubahan data penting, lengkap dengan pelaku dan rincian kolom yang berubah.</p>
                        </div>
                        <a href="cetak-audit.php?<?= e($queryCetak) ?>" target="_blank" rel="noopener" class="inline-flex items-center justify-center px-4 py-2.5 text-sm font-semibold text-white bg-primary rounded-base hover:bg-primary-700 transition-colors">
                            <i class="fas fa-file-pdf mr-2"></i> Cetak / Export PDF
                        </a>
                    </div>

                    <div class="flex flex-wrap gap-2 mb-4">
                        <a href="audit.php?preset=hari_ini" class="px-3 py-1.5 text-xs font-semibold border rounded-base transition-colors <?= $presetAktif('hari_ini') ?>">Hari ini</a>
                        <a href="audit.php?preset=7" class="px-3 py-1.5 text-xs font-semibold border rounded-base transition-colors <?= $presetAktif('7') ?>">7 hari</a>
                        <a href="audit.php?preset=30" class="px-3 py-1.5 text-xs font-semibold border rounded-base transition-colors <?= $presetAktif('30') ?>">30 hari terakhir</a>
                        <a href="audit.php?preset=bulan_ini" class="px-3 py-1.5 text-xs font-semibold border rounded-base transition-colors <?= $presetAktif('bulan_ini') ?>">Bulan ini</a>
                        <a href="audit.php?preset=bulan_lalu" class="px-3 py-1.5 text-xs font-semibold border rounded-base transition-colors <?= $presetAktif('bulan_lalu') ?>">Bulan lalu</a>
                    </div>

                    <form method="GET" action="audit.php" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end mb-6">
                        <div>
                            <label for="dari" class="block mb-1.5 text-xs font-semibold text-gray-600">Dari tanggal</label>
                            <input type="date" id="dari" name="dari" value="<?= e($dari) ?>" class="w-full bg-white border border-gray-300 text-gray-900 text-sm rounded-base px-3 py-2.5 focus:ring-primary-300 focus:border-primary">
                        </div>
                        <div>
                            <label for="sampai" class="block mb-1.5 text-xs font-semibold text-gray-600">Sampai tanggal</label>
                            <input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>" class="w-full bg-white border border-gray-300 text-gray-900 text-sm rounded-base px-3 py-2.5 focus:ring-primary-300 focus:border-primary">
                        </div>
                        <div>
                            <label for="tabel" class="block mb-1.5 text-xs font-semibold text-gray-600">Modul</label>
                            <select id="tabel" name="tabel" class="w-full bg-white border border-gray-300 text-gray-900 text-sm rounded-base px-3 py-2.5 focus:ring-primary-300 focus:border-primary">
                                <option value="">Semua modul</option>
                                <?php foreach ($listTabel as $t): ?>
                                    <option value="<?= e($t) ?>" <?= $filterTabel === $t ? 'selected' : '' ?>><?= e(QueryAdminAudit::labelModul((string) $t)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="aksi" class="block mb-1.5 text-xs font-semibold text-gray-600">Aksi</label>
                            <select id="aksi" name="aksi" class="w-full bg-white border border-gray-300 text-gray-900 text-sm rounded-base px-3 py-2.5 focus:ring-primary-300 focus:border-primary">
                                <option value="">Semua aksi</option>
                                <?php foreach ($listAksi as $a): ?>
                                    <option value="<?= e($a) ?>" <?= $filterAksi === $a ? 'selected' : '' ?>><?= e(QueryAdminAudit::labelAksi((string) $a)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="flex-1 px-4 py-2.5 text-sm font-semibold text-white bg-primary rounded-base hover:bg-primary-700 transition-colors">Terapkan</button>
                            <a href="audit.php" class="px-4 py-2.5 text-sm font-semibold text-primary bg-primary-50 border border-primary-100 rounded-base hover:bg-primary-100 transition-colors">Reset</a>
                        </div>
                    </form>

                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2 mb-3 text-xs text-gray-500">
                        <span>Periode: <strong class="text-gray-700"><?= e(QueryAdminAudit::waktuIndo($dari . ' 12:00:00')) ?></strong> s.d. <strong class="text-gray-700"><?= e(QueryAdminAudit::waktuIndo($sampai . ' 12:00:00')) ?></strong></span>
                        <span><?= (int) $total ?> baris ditemukan<?= $total > count($rows) ? ' · menampilkan ' . count($rows) . ' terbaru' : '' ?></span>
                    </div>

                    <?php if ($errorDb): ?>
                        <div class="p-4 mb-4 text-sm text-red-800 bg-red-100 border border-red-300 rounded-base">Data audit belum dapat dimuat. Silakan coba lagi.</div>
                    <?php elseif (empty($rows)): ?>
                        <div class="p-8 text-center text-gray-500 bg-gray-50/60 rounded-base border border-gray-100">
                            Tidak ada aktivitas pada rentang dan filter ini. Coba preset <strong>30 hari terakhir</strong> atau <strong>Bulan lalu</strong>.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto max-h-[650px] overflow-y-auto border border-gray-100 rounded-base">
                            <table class="w-full text-sm text-left">
                                <thead class="sticky top-0 z-10 bg-gray-50 text-xs uppercase text-gray-500">
                                    <tr>
                                        <th class="px-4 py-3 whitespace-nowrap">Waktu</th>
                                        <th class="px-4 py-3">Pelaku</th>
                                        <th class="px-4 py-3">Aksi</th>
                                        <th class="px-4 py-3">Modul</th>
                                        <th class="px-4 py-3">Data</th>
                                        <th class="px-4 py-3">Perubahan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <?php foreach ($rows as $row): ?>
                                        <?php
                                        $labelData = trim((string) ($row['label_data'] ?? ''));
                                        if ($labelData === '') {
                                            $labelData = '#' . (int) $row['record_id'];
                                        }
                                        $aksi = strtoupper((string) $row['aksi']);
                                        $badgeAksi = match ($aksi) {
                                            'INSERT' => 'bg-emerald-100 text-emerald-800',
                                            'UPDATE' => 'bg-amber-100 text-amber-800',
                                            'DELETE' => 'bg-red-100 text-red-800',
                                            default  => 'bg-gray-100 text-gray-700',
                                        };
                                        ?>
                                        <tr class="bg-white hover:bg-gray-50/60 transition-colors align-top">
                                            <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-600"><?= e(QueryAdminAudit::waktuIndo((string) $row['created_at'])) ?></td>
                                            <td class="px-4 py-3">
                                                <div class="font-semibold text-gray-900"><?= e($row['pelaku']) ?></div>
                                                <div class="text-xs text-gray-500 capitalize"><?= e($row['peran_pelaku']) ?></div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="inline-flex px-2.5 py-1 text-xs font-semibold rounded-base <?= $badgeAksi ?>"><?= e(QueryAdminAudit::labelAksi($aksi)) ?></span>
                                            </td>
                                            <td class="px-4 py-3 text-gray-700"><?= e(QueryAdminAudit::labelModul((string) $row['tabel'])) ?></td>
                                            <td class="px-4 py-3">
                                                <div class="font-medium text-gray-900"><?= e($labelData) ?></div>
                                                <div class="text-xs text-gray-400">#<?= (int) $row['record_id'] ?></div>
                                            </td>
                                            <td class="px-4 py-3 text-xs text-gray-600 max-w-md"><?= e(QueryAdminAudit::ringkasPerubahan($row)) ?></td>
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
    <script src="./../assets/js/app.js"></script>
    <script src="./../node_modules/flowbite/dist/flowbite.min.js"></script>
    <script src="./../assets/js/flowbite-init.js"></script>
</body>

</html>
