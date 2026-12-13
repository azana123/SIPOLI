<?php
declare(strict_types=1);

final class QueryAdminResep {
    public static function todayDb() {
        return db()->query("SELECT fn_today()::text")->fetchColumn();
    }

    public static function stat(array $params) {
        $stmt = db()->prepare("
        SELECT 
            COUNT(*) FILTER (WHERE po.status <> 'dibatalkan') AS total_hari_ini,
            COUNT(*) FILTER (WHERE po.status = 'menunggu')    AS total_menunggu,
            COUNT(*) FILTER (WHERE po.status = 'disiapkan')   AS total_diproses,
            COUNT(*) FILTER (WHERE po.status = 'diserahkan')  AS total_selesai
        FROM permintaan_obat po
        JOIN pemeriksaan pm ON pm.id = po.pemeriksaan_id
        WHERE pm.tanggal = :tanggal
    ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function det(array $params) {
        $stmt = db()->prepare("
            SELECT 
                po.id AS permintaan_id,
                concat('RSP-', lpad(po.id::text, 3, '0')) AS kode_resep,
                po.status,
                po.catatan AS catatan_apotek,
                po.created_at,
                po.waktu_diserahkan,
                po.dicetak_at,
                po.jumlah_cetak,
                adm.nama AS nama_admin,
                pm.id AS pemeriksaan_id,
                pm.tanggal,
                pm.data_pemeriksaan->>'diagnosa' AS diagnosa,
                pm.data_pemeriksaan->>'catatan' AS catatan_dokter,
                ps.id AS pasien_id,
                ps.nama AS nama_pasien,
                ps.nim_nip,
                ps.riwayat_alergi,
                COALESCE(d.nama, dc.nama, adm2.nama, 'Petugas klinik') AS nama_dokter,
                d.no_str,
                pol.nama AS nama_poli
            FROM permintaan_obat po
            JOIN pemeriksaan pm ON pm.id  = po.pemeriksaan_id
            JOIN pasien ps      ON ps.id  = pm.pasien_id
            JOIN poli pol       ON pol.id = pm.poli_id
            LEFT JOIN dokter d  ON d.id   = pm.dokter_id
            LEFT JOIN admin adm2 ON adm2.id = pm.admin_id
            LEFT JOIN data_civitas dc ON adm2.nim_nip = dc.nim_nip
            LEFT JOIN admin adm ON adm.id = po.diproses_oleh
            WHERE po.id = :id
        ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function items(array $params) {
        $stmt = db()->prepare("
            SELECT
                ro.id AS resep_obat_id,
                ro.jumlah,
                ro.aturan_pakai,
                ro.obat_id,
                ro.nama_obat_luar,
                ro.satuan_luar,
                ro.status_item,
                ro.stok_dipotong,
                ro.diproses_at,
                o.kode_obat,
                o.nama_obat,
                o.bentuk,
                o.satuan,
                o.stok AS stok_saat_ini,
                o.is_active,
                o.tanggal_kadaluarsa,
                COALESCE(o.nama_obat, ro.nama_obat_luar) AS nama_item,
                COALESCE(o.satuan, ro.satuan_luar, '-') AS satuan_item,
                COALESCE(o.bentuk, 'Obat luar') AS bentuk_item,
                lso.stok_sebelum,
                lso.stok_sesudah,
                CASE
                    WHEN ro.obat_id IS NULL THEN 'obat_luar'
                    WHEN o.id IS NULL THEN 'tidak_ditemukan'
                    WHEN NOT o.is_active THEN 'nonaktif'
                    WHEN o.tanggal_kadaluarsa IS NOT NULL AND o.tanggal_kadaluarsa < fn_today() THEN 'kadaluarsa'
                    WHEN o.stok <= 0 THEN 'habis'
                    WHEN o.stok < ro.jumlah THEN 'kurang'
                    ELSE 'tersedia'
                END AS ketersediaan
            FROM resep_obat ro
            LEFT JOIN obat o ON o.id = ro.obat_id
            LEFT JOIN LATERAL (
                SELECT stok_sebelum, stok_sesudah
                FROM log_stok_obat l
                WHERE l.resep_obat_id = ro.id
                ORDER BY l.id DESC
                LIMIT 1
            ) lso ON TRUE
            WHERE ro.pemeriksaan_id = :pem_id
            ORDER BY ro.id ASC
        ");
        $stmt->execute($params);
        return $stmt;
    }

    /** @return array<string,string> */
    public static function pengaturanKlinik(): array {
        $rows = db()->query("SELECT kunci, nilai FROM pengaturan_klinik")->fetchAll();
        $hasil = [];
        foreach ($rows as $row) {
            $hasil[(string) $row['kunci']] = (string) $row['nilai'];
        }
        return $hasil;
    }
}
