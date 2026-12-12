<?php
declare(strict_types=1);

final class QueryPasienDokter {
    // Baris dokter aktif mentah beserta jam praktiknya
    public static function mentah(int $limit = 6): array {
        return db()->query("
            SELECT d.id, d.nama, d.profesi, d.jenis_kelamin, po.id AS poli_id, po.nama AS poli, po.butuh_reservasi,
                   MIN(j.jam_mulai)::text AS jam_mulai,
                   MAX(j.jam_selesai)::text AS jam_selesai,
                   EXISTS (
                       SELECT 1
                         FROM jadwal ja
                        WHERE ja.dokter_id = d.id
                          AND ja.tanggal >= fn_today()
                          AND ja.status <> 'tutup'
                          AND fn_status_efektif_jadwal(ja.status, ja.tanggal, ja.jam_selesai) <> 'selesai'
                   ) AS ada_jadwal,
                   vt.tanggal::text AS jadwal_terdekat_tanggal,
                   vt.jam_mulai::text AS jadwal_terdekat_mulai,
                   vt.jam_selesai::text AS jadwal_terdekat_selesai,
                   (vt.tanggal - fn_today())::int AS jadwal_selisih_hari,
                   vt.sisa_kuota AS jadwal_terdekat_sisa,
                   EXISTS (
                       SELECT 1
                         FROM jadwal jt
                        WHERE jt.poli_id = po.id
                          AND jt.tanggal = fn_today()
                          AND jt.status <> 'tutup'
                          AND (NOW() AT TIME ZONE 'Asia/Jakarta')::time BETWEEN jt.jam_mulai AND jt.jam_selesai
                   ) AS buka_sekarang,
                   (SELECT MIN(jt.jam_mulai)::text
                      FROM jadwal jt
                     WHERE jt.poli_id = po.id
                       AND jt.tanggal = fn_today()
                       AND jt.status <> 'tutup') AS jam_hari_ini_mulai,
                   (SELECT MAX(jt.jam_selesai)::text
                      FROM jadwal jt
                     WHERE jt.poli_id = po.id
                       AND jt.tanggal = fn_today()
                       AND jt.status <> 'tutup') AS jam_hari_ini_selesai,
                   (SELECT string_agg(DISTINCT dd.nama, ', ')
                      FROM jadwal jt
                      JOIN dokter dd ON dd.id = jt.dokter_id
                     WHERE jt.poli_id = po.id
                       AND jt.tanggal = fn_today()
                       AND jt.status <> 'tutup') AS dokter_hari_ini
            FROM dokter d
            JOIN poli po ON po.id = d.poli_id
            LEFT JOIN jadwal j ON j.dokter_id = d.id AND j.tanggal >= fn_today() AND j.status <> 'tutup'
                              AND fn_status_efektif_jadwal(j.status, j.tanggal, j.jam_selesai) <> 'selesai'
            LEFT JOIN LATERAL (
                SELECT v.tanggal, v.jam_mulai, v.jam_selesai, v.sisa_kuota
                  FROM v_jadwal_tersedia v
                 WHERE v.dokter_id = d.id
                   AND v.sisa_kuota > 0
                 ORDER BY v.tanggal ASC, v.jam_mulai ASC
                 LIMIT 1
            ) vt ON TRUE
            WHERE d.is_active = TRUE
            GROUP BY d.id, d.nama, d.profesi, d.jenis_kelamin, po.id, po.nama, po.butuh_reservasi,
                     vt.tanggal, vt.jam_mulai, vt.jam_selesai, vt.sisa_kuota
            ORDER BY d.id
            LIMIT {$limit}
        ")->fetchAll();
    }

    // Daftar dokter aktif untuk ditampilkan di beranda publik
    public static function daftar(): array
    {
        $baris = self::mentah();
        foreach ($baris as &$row) {
            $row['jam'] = $row['jam_mulai'] !== null
                ? FormatPasien::jam($row['jam_mulai']) . ' – ' . FormatPasien::jam($row['jam_selesai'])
                : 'Jadwal belum tersedia';
            $row['jam_hari_ini'] = $row['jam_hari_ini_mulai'] !== null
                ? FormatPasien::jam($row['jam_hari_ini_mulai']) . ' – ' . FormatPasien::jam($row['jam_hari_ini_selesai'])
                : '';

            // Jadwal terdekat yang masih bisa direservasi (bukan sekadar jam operasional).
            if ($row['jadwal_terdekat_tanggal'] !== null) {
                $selisih = $row['jadwal_selisih_hari'] !== null ? (int) $row['jadwal_selisih_hari'] : -1;
                $labelHari = $selisih === 0
                    ? 'Hari ini'
                    : ($selisih === 1 ? 'Besok' : FormatPasien::tanggalPendek((string) $row['jadwal_terdekat_tanggal']));
                $row['jadwal_terdekat_label'] = $labelHari . ' · '
                    . FormatPasien::jam($row['jadwal_terdekat_mulai']) . '–'
                    . FormatPasien::jam($row['jadwal_terdekat_selesai']);
                $row['ada_jadwal_reservasi'] = true;
            } else {
                $row['jadwal_terdekat_label'] = '';
                $row['ada_jadwal_reservasi'] = false;
            }
            $row['jadwal_terdekat_sisa'] = $row['jadwal_terdekat_sisa'] !== null
                ? (int) $row['jadwal_terdekat_sisa']
                : 0;

            // PDO pgsql bisa mengembalikan bool sebagai true/false atau 't'/'f'.
            $row['butuh_reservasi'] = in_array($row['butuh_reservasi'], [true, 1, '1', 't', 'true'], true);
            $row['buka_sekarang']   = in_array($row['buka_sekarang'], [true, 1, '1', 't', 'true'], true);
            $row['ada_jadwal']      = in_array($row['ada_jadwal'], [true, 1, '1', 't', 'true'], true);
        }
        return $baris;
    }

    // Profil satu dokter (dipakai halaman jadwal pasien)
    public static function profil(int $dokterId): ?array
    {
        if ($dokterId <= 0) {
            return null;
        }
        $stmt = db()->prepare("
            SELECT d.id, d.nama, d.profesi, d.deskripsi, d.jenis_kelamin, po.nama AS poli
              FROM dokter d
              JOIN poli po ON po.id = d.poli_id
             WHERE d.id = :id AND d.is_active = TRUE
             LIMIT 1
        ");
        $stmt->execute([':id' => $dokterId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
