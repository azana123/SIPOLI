<?php
declare(strict_types=1);

final class QueryAdminJadwal {
    public static function todayDb() {
        return db()->query("SELECT fn_today()::text")->fetchColumn();
    }

    public static function statusEfektifSql(string $alias = 'j'): string
    {
        // Satu aturan untuk seluruh aplikasi; logikanya ada di fn_status_efektif_jadwal().
        return "fn_status_efektif_jadwal({$alias}.status, {$alias}.tanggal, {$alias}.jam_selesai)";
    }

    public static function listPoli() {
        return db()->query("
        SELECT id, nama, butuh_reservasi, kuota_harian, durasi_menit
        FROM poli
        ORDER BY id ASC
    ")->fetchAll();
    }

    public static function listDokter() {
        return db()->query("
        SELECT d.id, d.poli_id, d.nama, d.profesi, p.nama AS nama_poli
        FROM dokter d
        JOIN users u ON d.user_id = u.id
        JOIN poli p  ON d.poli_id = p.id
        WHERE d.is_active = TRUE AND u.is_active = TRUE
        ORDER BY d.poli_id ASC, d.nama ASC
    ")->fetchAll();
    }

    /** Jam tutup & jeda antar-blok dari pengaturan_klinik (dengan default). */
    public static function pengaturanJadwal(): array {
        $set = [
            'jam_tutup' => '20:00',
            'jeda_antar_blok_menit' => 30,
        ];
        $rows = db()->query("
            SELECT kunci, nilai FROM pengaturan_klinik
             WHERE kunci IN ('jam_tutup', 'jeda_antar_blok_menit')
        ")->fetchAll();
        foreach ($rows as $r) {
            $nilai = trim((string) $r['nilai']);
            if ($r['kunci'] === 'jam_tutup' && preg_match('/^\d{2}:\d{2}/', $nilai)) {
                $set['jam_tutup'] = substr($nilai, 0, 5);
            } elseif ($r['kunci'] === 'jeda_antar_blok_menit' && ctype_digit($nilai)) {
                $set['jeda_antar_blok_menit'] = (int) $nilai;
            }
        }
        return $set;
    }

    /**
     * Info slot per poli per tanggal (jumlah slot & jam selesai blok terakhir)
     * untuk petunjuk di form. Key: "poli_id|tanggal".
     */
    public static function slotHarian(string $awal, string $akhir): array {
        $stmt = db()->prepare("
            SELECT poli_id, tanggal::text AS tanggal, COUNT(*)::int AS jumlah,
                   MAX(jam_selesai)::text AS selesai_terakhir
              FROM jadwal
             WHERE tanggal BETWEEN :awal AND :akhir
               AND status <> 'tutup'
             GROUP BY poli_id, tanggal
        ");
        $stmt->execute([':awal' => $awal, ':akhir' => $akhir]);
        $peta = [];
        foreach ($stmt->fetchAll() as $r) {
            $peta[$r['poli_id'] . '|' . $r['tanggal']] = [
                'jumlah'  => (int) $r['jumlah'],
                'selesai' => substr((string) $r['selesai_terakhir'], 0, 5),
            ];
        }
        return $peta;
    }

    public static function stats(array $params) {
        $statusEfektif = self::statusEfektifSql('j');
        $stmt = db()->prepare("
        SELECT 
            j.id, j.kuota, j.status, j.dipublikasi, p.nama AS nama_poli, p.butuh_reservasi,
            {$statusEfektif} AS status_efektif,
            (SELECT COUNT(*) FROM reservasi r WHERE r.jadwal_id = j.id AND r.status <> 'dibatalkan') AS rsv_aktif
        FROM jadwal j
        JOIN poli p ON p.id = j.poli_id
        WHERE j.tanggal = :tanggal AND j.status <> 'tutup'
    ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function detail(array $params) {
        $statusEfektif = self::statusEfektifSql('j');
        $stmt = db()->prepare("
            SELECT 
                j.id, j.poli_id, p.nama AS nama_poli, p.butuh_reservasi, p.kuota_harian,
                (EXTRACT(EPOCH FROM (j.jam_selesai - j.jam_mulai)) / 60)::int AS durasi_menit,
                j.dokter_id, d.nama AS nama_dokter, d.profesi,
                j.tanggal, j.jam_mulai, j.jam_selesai, j.kuota, j.status, j.dipublikasi,
                {$statusEfektif} AS status_efektif,
                (
                    SELECT COUNT(*) FROM reservasi r
                    WHERE r.jadwal_id = j.id AND r.status <> 'dibatalkan'
                ) AS terisi_online,
                (
                    SELECT COUNT(*) FROM antrean a
                    WHERE a.jadwal_id = j.id AND a.reservasi_id IS NULL AND a.status <> 'batal'
                ) AS terisi_offline_jadwal,
                (
                    SELECT COUNT(*) FROM antrean a
                    WHERE a.poli_id = j.poli_id AND a.tanggal = j.tanggal AND a.reservasi_id IS NULL AND a.status <> 'batal'
                ) AS terisi_walkin_poli
            FROM jadwal j
            JOIN poli p ON p.id = j.poli_id
            LEFT JOIN dokter d ON d.id = j.dokter_id
            WHERE j.id = :id
        ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function pasien(array $params) {
        $stmt = db()->prepare("
                    SELECT 
                        ps.nama AS nama_pasien,
                        ps.nim_nip,
                        r.no_reservasi AS kode_tiket,
                        'Reservasi Online' AS sumber,
                        r.status
                    FROM reservasi r
                    JOIN pasien ps ON ps.id = r.pasien_id
                    WHERE r.jadwal_id = :jadwal_id
                    ORDER BY r.created_at ASC
                ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function pasien2(array $params) {
        $stmt = db()->prepare("
                    SELECT 
                        ps.nama AS nama_pasien,
                        ps.nim_nip,
                        concat('ANT-', lpad(a.no_antrean::text, 3, '0')) AS kode_tiket,
                        CASE WHEN a.reservasi_id IS NOT NULL THEN 'Reservasi Online' ELSE 'Kunjungan Langsung' END AS sumber,
                        a.status
                    FROM antrean a
                    JOIN pasien ps ON ps.id = a.pasien_id
                    WHERE a.poli_id = :poli_id AND a.tanggal = :tanggal
                    ORDER BY a.no_antrean ASC
                ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function edit(array $params) {
        $statusEfektif = self::statusEfektifSql('j');
        $stmt = db()->prepare("
            SELECT j.*, p.butuh_reservasi, p.kuota_harian,
                   {$statusEfektif} AS status_efektif
            FROM jadwal j
            JOIN poli p ON p.id = j.poli_id
            WHERE j.id = :id
        ");
        $stmt->execute($params);
        return $stmt;
    }
}
