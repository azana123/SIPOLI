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

function tanggalResepIndo(string $dateStr): string
{
    $bulan = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

$permintaanId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$detail = null;
$items  = [];
$klinik = [];
$error  = null;

try {
    if ($permintaanId > 0) {
        $stmt = QueryAdminResep::det([':id' => $permintaanId]);
        $detail = $stmt->fetch() ?: null;
        if ($detail) {
            $stmtItems = QueryAdminResep::items([':pem_id' => $detail['pemeriksaan_id']]);
            foreach ($stmtItems->fetchAll() as $item) {
                if (in_array($item['status_item'], ['perlu_luar', 'ditebus_luar'], true)) {
                    $items[] = $item;
                }
            }
        }
        $klinik = QueryAdminResep::pengaturanKlinik();
    }
} catch (PDOException $ex) {
    error_log('[cetak-resep] ' . $ex->getMessage());
    $error = 'Data resep belum dapat dimuat.';
}

if ($detail === null) {
    http_response_code(404);
    $error = $error ?? 'Data resep tidak ditemukan.';
}

$namaKlinik = $klinik['nama_klinik'] ?? 'Klinik';
$alamat     = $klinik['alamat_klinik'] ?? '';
$telepon    = $klinik['telepon_klinik'] ?? '';
$email      = $klinik['email_klinik'] ?? '';
$kota       = $klinik['kota_klinik'] ?? '';
$catatan    = $klinik['catatan_klinik'] ?? '';
$adaItem    = $items !== [];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Resep <?= $detail ? e($detail['kode_resep']) : '' ?> | SIPOLI</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #e5e7eb;
            color: #111827;
            font-family: "Segoe UI", Arial, sans-serif;
            font-size: 13px;
            line-height: 1.4;
        }
        .toolbar {
            position: sticky;
            top: 0;
            display: flex;
            justify-content: center;
            gap: 10px;
            padding: 12px;
            background: #111827;
        }
        .toolbar button, .toolbar a {
            border: 0;
            border-radius: 6px;
            padding: 9px 18px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .toolbar .cetak { background: #0f7485; color: #fff; }
        .toolbar .kembali { background: #fff; color: #111827; }
        .paper {
            width: 210mm;
            min-height: 148mm;
            margin: 18px auto;
            padding: 14mm 16mm;
            background: #fff;
            box-shadow: 0 6px 24px rgba(0, 0, 0, .15);
        }
        .kop {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            border-bottom: 2px solid #0f7485;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .kop h1 { margin: 0; font-size: 19px; color: #0f7485; letter-spacing: .3px; }
        .kop p { margin: 2px 0; font-size: 11px; color: #4b5563; }
        .kop .kanan { text-align: right; }
        .kop .kanan strong { display: block; font-size: 15px; color: #111827; }
        .judul { text-align: center; margin: 0 0 2px; font-size: 17px; letter-spacing: 2px; text-transform: uppercase; }
        .subjudul { text-align: center; margin: 0 0 10px; font-size: 11px; color: #6b7280; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 24px; margin-bottom: 10px; }
        .meta div { display: flex; gap: 6px; }
        .meta span:first-child { width: 70px; color: #6b7280; }
        .meta span:last-child { font-weight: 600; }
        .alergi { margin: -2px 0 8px; padding: 5px 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 11px; font-weight: 600; border-radius: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th {
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .4px;
            color: #374151;
            border-bottom: 1.5px solid #9ca3af;
            padding: 5px 8px;
        }
        td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.no { width: 26px; color: #6b7280; }
        td.jumlah { width: 90px; white-space: nowrap; }
        .nama { font-weight: 700; }
        .ket { font-size: 11px; color: #6b7280; }
        .aturan { font-size: 12px; }
        .catatan {
            border: 1px dashed #9ca3af;
            border-radius: 5px;
            padding: 6px 10px;
            font-size: 11px;
            color: #4b5563;
            margin-bottom: 10px;
        }
        .ttd { display: flex; justify-content: flex-end; }
        .ttd div { text-align: center; min-width: 200px; }
        .ttd .ruang { height: 36px; }
        .ttd .nama { border-top: 1px solid #111827; display: inline-block; padding-top: 3px; min-width: 180px; font-weight: 700; }
        .ttd .str { font-size: 10px; color: #6b7280; }
        .tidak-ada { padding: 24px; text-align: center; color: #6b7280; border: 1px dashed #d1d5db; border-radius: 6px; }
        .error { max-width: 480px; margin: 40px auto; background: #fff; padding: 24px; border-radius: 8px; text-align: center; color: #991b1b; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .paper { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            @page { size: A5 landscape; margin: 8mm; }

            thead { display: table-header-group; }
            tr, .alergi, .catatan, .ttd, .footer {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <button type="button" class="cetak" onclick="window.print()">Cetak Resep</button>
        <a class="kembali" href="<?= e(url('admin/resep.php' . ($detail ? '?id=' . (int) $detail['permintaan_id'] : ''))) ?>">Kembali</a>
    </div>

    <?php if ($detail === null): ?>
        <div class="error"><?= e($error) ?></div>
    <?php else: ?>
        <div class="paper">
            <div class="kop">
                <div>
                    <h1><?= e($namaKlinik) ?></h1>
                    <?php if ($alamat !== ''): ?><p><?= e($alamat) ?></p><?php endif; ?>
                    <p>
                        <?php if ($telepon !== ''): ?>Telp. <?= e($telepon) ?><?php endif; ?>
                        <?php if ($telepon !== '' && $email !== ''): ?> &middot; <?php endif; ?>
                        <?php if ($email !== ''): ?><?= e($email) ?><?php endif; ?>
                    </p>
                </div>
                <div class="kanan">
                    <strong>RESEP LUAR</strong>
                    <p><?= e($detail['kode_resep']) ?></p>
                    <p><?= e(tanggalResepIndo($detail['created_at'])) ?></p>
                </div>
            </div>

            <h2 class="judul">Resep Obat</h2>
            <p class="subjudul">Untuk ditebus di apotek luar</p>

            <div class="meta">
                <div><span>Pasien</span><span><?= e($detail['nama_pasien']) ?></span></div>
                <div><span>NIM/NIP</span><span><?= e($detail['nim_nip']) ?></span></div>
                <div><span>Poli</span><span><?= e($detail['nama_poli']) ?></span></div>
                <div><span>Dokter</span><span><?= e($detail['nama_dokter']) ?></span></div>
            </div>

            <?php if (!empty($detail['riwayat_alergi'])): ?>
                <div class="alergi">Riwayat alergi: <?= e($detail['riwayat_alergi']) ?></div>
            <?php endif; ?>

            <?php if (!$adaItem): ?>
                <div class="tidak-ada">
                    Tidak ada obat yang perlu ditebus di apotek luar. Seluruh obat pada resep ini sudah diserahkan oleh klinik.
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama obat</th>
                            <th class="jumlah">Jumlah</th>
                            <th>Aturan pakai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $i => $item): ?>
                            <tr>
                                <td class="no"><?= $i + 1 ?>.</td>
                                <td>
                                    <div class="nama"><?= e($item['nama_item']) ?></div>
                                    <div class="ket">
                                        <?= e($item['bentuk_item']) ?>
                                        <?php if ($item['kode_obat'] && $item['kode_obat'] !== '-'): ?> &middot; <?= e($item['kode_obat']) ?><?php endif; ?>
                                    </div>
                                </td>
                                <td class="jumlah"><?= (int) $item['jumlah'] ?> <?= e($item['satuan_item']) ?></td>
                                <td class="aturan"><?= e($item['aturan_pakai'] ?: 'Sesuai anjuran dokter') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="footer">
                <?php if ($catatan !== ''): ?>
                    <div class="catatan"><?= e($catatan) ?></div>
                <?php endif; ?>

                <div class="ttd">
                    <div>
                        <div><?= e($kota !== '' ? $kota . ', ' : '') ?><?= e(tanggalResepIndo($detail['created_at'])) ?></div>
                        <div>Dokter pemeriksa,</div>
                        <div class="ruang"></div>
                        <div class="nama"><?= e($detail['nama_dokter']) ?></div>
                        <?php if (!empty($detail['no_str'])): ?>
                            <div class="str"><?= e($detail['no_str']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <script>
            window.addEventListener('load', function () {
                window.setTimeout(function () { window.print(); }, 350);
            });
        </script>
    <?php endif; ?>
</body>

</html>
