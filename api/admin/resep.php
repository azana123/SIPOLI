<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_boot.php';

api_method('POST');
api_role('admin');
api_write_guard();

$in     = api_input();
$action = api_str($in, 'action');

if ($action === 'proses_penyerahan') {
    $hasil   = ResepService::prosesPenyerahan($in);
    $pesan   = 'Penyerahan obat berhasil diproses.';
    if ((int) ($hasil['jumlah_perlu_luar'] ?? 0) > 0) {
        $pesan .= ' ' . (int) $hasil['jumlah_perlu_luar'] . ' obat perlu ditebus di apotek luar.';
    }
} elseif ($action === 'cetak_resep') {
    $permintaanId = api_int($in, 'permintaan_id');
    $adminId      = profil_id_sesi('admin');
    ResepService::catatCetak($permintaanId, $adminId);
    $hasil = ['permintaan_id' => $permintaanId];
    $pesan = 'Resep luar siap dicetak.';
} else {
    $hasil = ResepService::updateStatus($in);
    $pesan = 'Status resep berhasil diperbarui.';
}

api_success($hasil, $pesan);
