<?php
declare(strict_types=1);

final class QueryAdminPemeriksaan {
    /** Antrean Poli Umum hari ini yang belum ditangani dokter. */
    public static function daftar(): array {
        $stmt = db()->prepare("
            SELECT a.id AS antrean_id, a.no_antrean, a.status, a.waktu_daftar,
                   ps.id AS pasien_id, ps.nama AS nama_pasien, ps.nim_nip,
                   ps.status_civitas, ps.riwayat_alergi,
                   po.nama AS nama_poli, j.jam_mulai
              FROM antrean a
              JOIN pasien ps ON ps.id = a.pasien_id
              JOIN poli   po ON po.id = a.poli_id
              LEFT JOIN jadwal j ON j.id = a.jadwal_id
             WHERE a.tanggal = fn_today()
               AND a.dokter_id IS NULL
               AND po.butuh_reservasi = FALSE
               AND a.status IN ('menunggu', 'diperiksa')
             ORDER BY a.no_antrean ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Jumlah antrean Umum yang menunggu, untuk badge menu. */
    public static function belumDiperiksa(): int {
        $stmt = db()->prepare("
            SELECT COUNT(*) FROM antrean a
              JOIN poli p ON p.id = a.poli_id
             WHERE a.tanggal = fn_today()
               AND a.dokter_id IS NULL
               AND p.butuh_reservasi = FALSE
               AND a.status = 'menunggu'
        ");
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /** Admin mulai memeriksa antrean Umum yang tidak bert dokter. */
    public static function mulai(int $antreanId, int $adminId): void {
        $stmt = db()->prepare("
            UPDATE antrean
               SET status = 'diperiksa',
                   admin_id = COALESCE(admin_id, :admin),
                   waktu_mulai = COALESCE(waktu_mulai, NOW())
             WHERE id = :id
               AND dokter_id IS NULL
               AND status IN ('menunggu', 'diperiksa')
               AND poli_id IN (SELECT id FROM poli WHERE butuh_reservasi = FALSE)
        ");
        $stmt->bindValue(':admin', $adminId, PDO::PARAM_INT);
        $stmt->bindValue(':id', $antreanId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /** Detail antrean untuk form pemeriksaan admin. */
    public static function dataAnt(int $antreanId): ?array {
        $stmt = db()->prepare("
            SELECT a.id AS antrean_id, a.no_antrean, a.status, a.waktu_daftar,
                   ps.id AS pasien_id, ps.nama AS nama_pasien, ps.nim_nip,
                   ps.status_civitas, ps.riwayat_alergi,
                   po.nama AS nama_poli, j.jam_mulai
              FROM antrean a
              JOIN pasien ps ON ps.id = a.pasien_id
              JOIN poli   po ON po.id = a.poli_id
              LEFT JOIN jadwal j ON j.id = a.jadwal_id
             WHERE a.id = :id
               AND a.dokter_id IS NULL
               AND po.butuh_reservasi = FALSE
               AND a.status = 'diperiksa'
             LIMIT 1
        ");
        $stmt->execute([':id' => $antreanId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
