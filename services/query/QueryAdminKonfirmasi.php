<?php
declare(strict_types=1);

final class QueryAdminKonfirmasi {
    public static function todayDb() {
        return db()->query("SELECT fn_today()::text")->fetchColumn();
    }

    /**
     * Daftar poli yang bisa dipilih pada filter konfirmasi H-1.
     * Hanya poli yang memang memakai reservasi (Poli Gigi, Konseling).
     */
    public static function poliList(): array {
        return db()->query("
            SELECT id, nama
            FROM poli
            WHERE butuh_reservasi = TRUE
            ORDER BY id ASC
        ")->fetchAll();
    }

    /**
     * Ringkasan jumlah reservasi per status konfirmasi.
     */
    public static function st(string $tanggal, ?int $poliId = null) {
        $where  = ["j.tanggal = :tgl"];
        $params = [':tgl' => $tanggal];

        if ($poliId !== null && $poliId > 0) {
            $where[] = "j.poli_id = :poli_id";
            $params[':poli_id'] = $poliId;
        }

        $stmt = db()->prepare("
            SELECT
                COUNT(*) FILTER (WHERE r.status <> 'dibatalkan') AS total,
                COUNT(*) FILTER (WHERE r.status = 'menunggu') AS menunggu,
                COUNT(*) FILTER (WHERE r.status = 'dikonfirmasi') AS hadir,
                COUNT(*) FILTER (WHERE r.status IN ('dibatalkan', 'tidak_hadir')) AS batal
            FROM reservasi r
            JOIN jadwal j ON j.id = r.jadwal_id
            WHERE " . implode(' AND ', $where) . "
        ");
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Daftar reservasi yang perlu dikonfirmasi H-1 untuk semua poli.
     */
    public static function daftar(string $tanggal, string $q = '', string $status = '', ?int $poliId = null): array {
        $where  = ["j.tanggal = :tgl"];
        $params = [':tgl' => $tanggal];

        if ($poliId !== null && $poliId > 0) {
            $where[] = "j.poli_id = :poli_id";
            $params[':poli_id'] = $poliId;
        }
        if ($q !== '') {
            $where[] = "(p.nama ILIKE :q OR p.nim_nip ILIKE :q OR r.no_reservasi ILIKE :q)";
            $params[':q'] = '%' . $q . '%';
        }
        if (in_array($status, ['menunggu', 'dikonfirmasi', 'dibatalkan', 'tidak_hadir'], true)) {
            $where[] = "r.status = :status";
            $params[':status'] = $status;
        } else {
            $where[] = "r.status <> 'dibatalkan'";
        }

        $sql = "
            SELECT
                r.id AS reservasi_id,
                r.no_reservasi,
                r.status,
                r.konfirmasi_diminta_at,
                r.dikonfirmasi_at,
                p.nama AS nama_pasien,
                p.nim_nip,
                p.no_hp,
                po.nama AS nama_poli,
                j.tanggal AS tanggal_kunjungan,
                j.jam_mulai,
                j.jam_selesai,
                d.nama AS nama_dokter
            FROM reservasi r
            JOIN pasien p ON p.id = r.pasien_id
            JOIN jadwal j ON j.id = r.jadwal_id
            JOIN poli po ON po.id = j.poli_id
            LEFT JOIN dokter d ON d.id = j.dokter_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY po.nama ASC, j.jam_mulai ASC, r.created_at ASC
        ";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function m(int $reservasiId) {
        $stmt = db()->prepare("
            SELECT r.id AS reservasi_id, r.no_reservasi, p.nama AS nama_pasien, p.nim_nip, p.status_civitas,
                   po.nama AS nama_poli, j.tanggal, j.jam_mulai, j.jam_selesai
            FROM reservasi r
            JOIN pasien p ON p.id = r.pasien_id
            JOIN jadwal j ON j.id = r.jadwal_id
            JOIN poli po  ON po.id = j.poli_id
            WHERE r.id = :id
        ");
        $stmt->execute([':id' => $reservasiId]);
        return $stmt;
    }
}