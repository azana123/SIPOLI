<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/_boot.php';

api_method('POST');
api_role('admin');
api_write_guard();

$in    = api_input();
$hasil = match (api_action($in, ['create', 'update', 'soft_delete'])) {
    'create'      => JadwalService::create($in),
    'update'      => JadwalService::update($in),
    'soft_delete' => JadwalService::softDelete($in),
};

$pesan = 'Jadwal berhasil disimpan.';
if (isset($hasil['message']) && is_string($hasil['message']) && $hasil['message'] !== '') {
    $pesan = $hasil['message'];
    unset($hasil['message']);
}

api_success($hasil, $pesan);
