<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../middleware/check-role.php';
check_role('admin');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/_load.php';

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

$rows = [];
$total = 0;
$errorDb = false;

try {
    $hasil = QueryAdminAudit::daftar([
        'dari'   => $dari,
        'sampai' => $sampai,
        'tabel'  => $filterTabel,
        'aksi'   => $filterAksi,
        'limit'  => 1000,
    ]);
    $rows  = $hasil['rows'];
    $total = $hasil['total'];
} catch (PDOException $e) {
    $errorDb = true;
    error_log('[audit-cetak-read] ' . $e->getMessage());
}

$pengaturan = [];
try {
    $pengaturan = QueryAdminResep::pengaturanKlinik();
} catch (PDOException $e) {
    $pengaturan = [];
}

$namaKlinik = $pengaturan['nama_klinik'] ?? 'Klinik Politeknik Negeri Malang';
$alamat     = $pengaturan['alamat_klinik'] ?? '';
$telepon    = $pengaturan['telepon_klinik'] ?? '';
$email      = $pengaturan['email_klinik'] ?? '';
$kontak     = trim(implode(' · ', array_filter([$telepon, $email])));

$subFilter = [];
if ($filterTabel !== '') {
    $subFilter[] = 'Modul: ' . QueryAdminAudit::labelModul($filterTabel);
}
if ($filterAksi !== '') {
    $subFilter[] = 'Aksi: ' . QueryAdminAudit::labelAksi($filterAksi);
}

$queryKembali = http_build_query(array_filter([
    'dari'   => $dari,
    'sampai' => $sampai,
    'tabel'  => $filterTabel,
    'aksi'   => $filterAksi,
], static fn ($v) => $v !== ''));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Audit | SIPOLI</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px 20px 24px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            line-height: 1.35;
            color: #111827;
            background: #f3f4f6;
        }
        .toolbar {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 12px;
        }
        .toolbar button, .toolbar a {
            font: inherit;
            font-size: 12px;
            font-weight: 600;
            padding: 8px 14px;
            border-radius: 6px;
            border: 1px solid #0d6efd;
            background: #0d6efd;
            color: #fff;
            cursor: pointer;
            text-decoration: none;
        }
        .toolbar a { background: #fff; color: #0d6efd; }
        .lembar {
            background: #fff;
            padding: 18px 20px 22px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .12);
        }
        .kop {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid #111827;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .kop h1 { margin: 0 0 2px; font-size: 16px; letter-spacing: .2px; }
        .kop p { margin: 0; font-size: 9.5px; color: #374151; }
        .kop .kanan { text-align: right; font-size: 9.5px; color: #374151; }
        .judul { text-align: center; margin: 10px 0 2px; }
        .judul h2 { margin: 0; font-size: 13px; letter-spacing: .6px; text-transform: uppercase; }
        .judul p { margin: 3px 0 0; font-size: 9.5px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        thead { display: table-header-group; }
        th, td { border: 1px solid #9ca3af; padding: 3px 4px; vertical-align: top; }
        th { background: #e5e7eb; font-size: 9px; text-align: left; text-transform: uppercase; letter-spacing: .2px; }
        tbody tr:nth-child(even) { background: #f9fafb; }
        tr { page-break-inside: avoid; }
        .num { text-align: center; width: 3%; }
        .waktu { width: 13%; }
        .pelaku { width: 14%; }
        .aksi { width: 6%; }
        .modul { width: 10%; }
        .data { width: 14%; }
        .perubahan { width: 40%; }
        .muted { color: #6b7280; }
        .peran { font-size: 8.5px; color: #6b7280; text-transform: capitalize; }
        .kosong { padding: 24px; text-align: center; color: #6b7280; border: 1px dashed #9ca3af; margin-top: 12px; }
        .footer { margin-top: 10px; font-size: 8.5px; color: #6b7280; display: flex; justify-content: space-between; gap: 12px; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .lembar { box-shadow: none; padding: 0; }
            @page { size: A4 landscape; margin: 9mm; }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <a href="audit.php?<?= e($queryKembali) ?>">&larr; Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <div class="lembar">
        <div class="kop">
            <div>
                <h1><?= e($namaKlinik) ?></h1>
                <?php if ($alamat !== ''): ?><p><?= e($alamat) ?></p><?php endif; ?>
                <?php if ($kontak !== ''): ?><p><?= e($kontak) ?></p><?php endif; ?>
            </div>
            <div class="kanan">
                <div><strong>Log Audit Sistem</strong></div>
                <div>Dicetak: <?= e(QueryAdminAudit::waktuIndo($hariIni->format('Y-m-d H:i:s'))) ?></div>
            </div>
        </div>

        <div class="judul">
            <h2>Log Audit SIPOLI</h2>
            <p>
                Periode <?= e(QueryAdminAudit::waktuIndo($dari . ' 12:00:00')) ?>
                s.d. <?= e(QueryAdminAudit::waktuIndo($sampai . ' 12:00:00')) ?>
                <?php if ($subFilter): ?> &middot; <?= e(implode(' · ', $subFilter)) ?><?php endif; ?>
            </p>
        </div>

        <?php if ($errorDb): ?>
            <div class="kosong">Data audit belum dapat dimuat.</div>
        <?php elseif (empty($rows)): ?>
            <div class="kosong">Tidak ada aktivitas pada rentang dan filter ini.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th class="num">No</th>
                        <th class="waktu">Waktu (WIB)</th>
                        <th class="pelaku">Pelaku</th>
                        <th class="aksi">Aksi</th>
                        <th class="modul">Modul</th>
                        <th class="data">Data</th>
                        <th class="perubahan">Rincian Perubahan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $i => $row): ?>
                        <?php
                        $labelData = trim((string) ($row['label_data'] ?? ''));
                        if ($labelData === '') {
                            $labelData = '#' . (int) $row['record_id'];
                        }
                        ?>
                        <tr>
                            <td class="num"><?= $i + 1 ?></td>
                            <td class="waktu"><?= e(QueryAdminAudit::waktuIndo((string) $row['created_at'])) ?></td>
                            <td class="pelaku">
                                <div><strong><?= e($row['pelaku']) ?></strong></div>
                                <div class="peran"><?= e($row['peran_pelaku']) ?></div>
                            </td>
                            <td class="aksi"><?= e(QueryAdminAudit::labelAksi((string) $row['aksi'])) ?></td>
                            <td class="modul"><?= e(QueryAdminAudit::labelModul((string) $row['tabel'])) ?></td>
                            <td class="data">
                                <?= e($labelData) ?>
                                <div class="muted">#<?= (int) $row['record_id'] ?></div>
                            </td>
                            <td class="perubahan"><?= e(QueryAdminAudit::ringkasPerubahan($row)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="footer">
            <span>Menampilkan <?= count($rows) ?> dari <?= (int) $total ?> baris audit<?= $total > count($rows) ? ' (maksimal 1.000 baris per cetak)' : '' ?>.</span>
            <span>SIPOLI &middot; Sistem Informasi Poliklinik</span>
        </div>
    </div>
</body>

</html>
