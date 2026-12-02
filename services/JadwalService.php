<?php
declare(strict_types=1);

final class JadwalService {
    public static function create(array $in): array {
        $poliId     = api_int($in, 'poli_id');
        $dokterId   = api_int($in, 'dokter_id') ?: null;
        $tanggal    = api_str($in, 'tanggal');
        $jamMulai   = api_str($in, 'jam_mulai');
        $jamSelesai = api_str($in, 'jam_selesai');
        $kuota      = api_bool($in, 'tanpa_batas') ? null : (api_int($in, 'kuota') ?: null);
        $publikasi  = api_bool($in, 'dipublikasi');

        if ($poliId <= 0 || $tanggal === '' || $jamMulai === '' || $jamSelesai === '') {
            throw new ApiException('Poli, tanggal, jam mulai, dan jam selesai wajib diisi.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new ApiException('Format tanggal tidak valid.');
        }

        $id = api_transaction(static function (PDO $pdo) use (
            $poliId, $dokterId, $tanggal, $jamMulai, $jamSelesai, $kuota, $publikasi
        ): int {
            // Tolak pembuatan jadwal yang waktunya sudah lewat.
            $stmtCek = $pdo->prepare("
                SELECT fn_status_efektif_jadwal('buka', CAST(:tanggal AS date), CAST(:selesai AS time))
            ");
            $stmtCek->execute([':tanggal' => $tanggal, ':selesai' => $jamSelesai]);
            if ($stmtCek->fetchColumn() === 'selesai') {
                throw new ApiException('Tidak dapat membuat jadwal yang sudah lewat waktunya.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO jadwal (poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, kuota, dipublikasi)
                VALUES (:poli, :dokter, :tanggal, :mulai, :selesai, :kuota, :publikasi)
                RETURNING id
            ");
            $stmt->bindValue(':poli', $poliId, PDO::PARAM_INT);
            $stmt->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':tanggal', $tanggal);
            $stmt->bindValue(':mulai', $jamMulai);
            $stmt->bindValue(':selesai', $jamSelesai);
            $stmt->bindValue(':kuota', $kuota, $kuota === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':publikasi', $publikasi, PDO::PARAM_BOOL);
            $stmt->execute();
            return (int) $stmt->fetchColumn();
        });

        return ['id' => $id, 'tanggal' => $tanggal];
    }

    public static function update(array $in): array {
        $id         = api_int($in, 'id');
        $poliId     = api_int($in, 'poli_id');
        $dokterId   = api_int($in, 'dokter_id') ?: null;
        $tanggal    = api_str($in, 'tanggal');
        $jamMulai   = api_str($in, 'jam_mulai');
        $jamSelesai = api_str($in, 'jam_selesai');
        $kuota      = api_bool($in, 'tanpa_batas') ? null : (api_int($in, 'kuota') ?: null);
        $status           = api_str($in, 'status', 'buka');
        if (!in_array($status, ['buka', 'penuh', 'tutup'], true)) {
            $status = 'buka';
        }
        $publikasiDiminta = api_bool($in, 'dipublikasi');

        if ($id <= 0 || $poliId <= 0 || $tanggal === '' || $jamMulai === '' || $jamSelesai === '') {
            throw new ApiException('Data jadwal tidak lengkap.');
        }

        api_transaction(static function (PDO $pdo) use (
            $id, $poliId, $dokterId, $tanggal, $jamMulai, $jamSelesai, $kuota, $status, $publikasiDiminta
        ): void {
            // Jadwal lama untuk mendeteksi perubahan tanggal/jam
            $stmtLama = $pdo->prepare("
                SELECT tanggal::text AS tanggal,
                       jam_mulai::text AS jam_mulai, jam_selesai::text AS jam_selesai,
                       status
                FROM jadwal WHERE id = :id FOR UPDATE
            ");
            $stmtLama->execute([':id' => $id]);
            $lama = $stmtLama->fetch();
            if (!$lama) {
                throw new ApiException('Jadwal tidak ditemukan.', 404);
            }

            // Jika tanggal/jam hasil edit masih di masa lalu, jangan aktifkan
            // kembali: pertahankan status tersimpan apa adanya.
            $stmtCek = $pdo->prepare("
                SELECT fn_status_efektif_jadwal(:status, CAST(:tanggal AS date), CAST(:selesai AS time))
            ");
            $stmtCek->execute([':status' => $status, ':tanggal' => $tanggal, ':selesai' => $jamSelesai]);
            if ($stmtCek->fetchColumn() === 'selesai') {
                $status = $lama['status'];
            }
            $publikasi = $status === 'tutup' ? false : $publikasiDiminta;

            $stmt = $pdo->prepare("
                UPDATE jadwal
                   SET poli_id = :poli, dokter_id = :dokter, tanggal = :tanggal,
                       jam_mulai = :mulai, jam_selesai = :selesai, kuota = :kuota,
                       status = :status, dipublikasi = :publikasi
                 WHERE id = :id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->bindValue(':poli', $poliId, PDO::PARAM_INT);
            $stmt->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':tanggal', $tanggal);
            $stmt->bindValue(':mulai', $jamMulai);
            $stmt->bindValue(':selesai', $jamSelesai);
            $stmt->bindValue(':kuota', $kuota, $kuota === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':status', $status);
            $stmt->bindValue(':publikasi', $publikasi, PDO::PARAM_BOOL);
            $stmt->execute();

            // 'tutup' dan 'penuh' adalah keputusan admin; jangan ditimpa
            // oleh hitungan otomatis berdasarkan kuota.
            if (!in_array($status, ['tutup', 'penuh'], true)) {
                $pdo->prepare('SELECT fn_hitung_status_jadwal(:id)')->execute([':id' => $id]);
            }

            // Notifikasi ke pasien yang sudah reservasi bila tanggal/jam berubah
            $berubah = $lama['tanggal'] !== $tanggal
                || substr($lama['jam_mulai'], 0, 5) !== substr($jamMulai, 0, 5)
                || substr($lama['jam_selesai'], 0, 5) !== substr($jamSelesai, 0, 5);
            if ($berubah) {
                $pesan = 'Jadwal pemeriksaan Anda diubah menjadi '
                    . FormatPasien::tanggalPanjang($tanggal) . ', '
                    . FormatPasien::jam($jamMulai) . ' – ' . FormatPasien::jam($jamSelesai)
                    . ' WIB. Silakan cek detail reservasi Anda.';
                $pdo->prepare("
                    INSERT INTO inbox (user_id, tipe, judul, pesan, butuh_aksi, ref_tipe, ref_id)
                    SELECT p.user_id, 'info', 'Jadwal pemeriksaan diubah', :pesan, FALSE, 'reservasi', r.id
                    FROM reservasi r
                    JOIN pasien p ON p.id = r.pasien_id
                    WHERE r.jadwal_id = :id
                      AND r.status NOT IN ('dibatalkan', 'selesai', 'tidak_hadir')
                ")->execute([':pesan' => $pesan, ':id' => $id]);
            }
        });

        return ['id' => $id, 'tanggal' => $tanggal];
    }

    public static function softDelete(array $in): array {
        $id = api_int($in, 'id');
        if ($id <= 0) {
            throw new ApiException('Jadwal tidak ditemukan.');
        }

        api_transaction(static function (PDO $pdo) use ($id): void {
            $pdo->prepare("
                UPDATE jadwal SET status = 'tutup', dipublikasi = FALSE WHERE id = :id
            ")->execute([':id' => $id]);
        });

        return ['id' => $id];
    }
}
