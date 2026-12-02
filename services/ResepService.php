<?php
declare(strict_types=1);

final class ResepService {
    public static function updateStatus(array $in): array {
        $id        = api_int($in, 'permintaan_id');
        $status    = api_str($in, 'status_baru');
        $catatan   = api_nullable_str($in, 'catatan');
        $adminId   = profil_id_sesi('admin') ?: null;

        if (!in_array($status, ['disiapkan', 'dibatalkan'], true)) {
            throw new ApiException(
                $status === 'diserahkan'
                    ? 'Gunakan aksi proses penyerahan untuk memotong stok obat.'
                    : 'Status pemrosesan resep tidak valid.'
            );
        }

        api_transaction(static function (PDO $pdo) use ($id, $status, $catatan, $adminId): void {
            $stmt = $pdo->prepare('
                SELECT id, status, pemeriksaan_id
                  FROM permintaan_obat
                 WHERE id = :id
                 FOR UPDATE
            ');
            $stmt->execute([':id' => $id]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new ApiException('Data permintaan resep tidak ditemukan.');
            }
            if (in_array($req['status'], ['diserahkan', 'dibatalkan'], true)) {
                throw new ApiException('Resep yang sudah selesai atau dibatalkan tidak dapat diubah lagi.');
            }

            $pdo->prepare("
                UPDATE permintaan_obat
                   SET status = :status::text,
                       diproses_oleh = COALESCE(:admin, diproses_oleh),
                       catatan = COALESCE(NULLIF(:catatan, ''), catatan)
                 WHERE id = :id
            ")->execute([
                ':status'  => $status,
                ':admin'   => $adminId,
                ':catatan' => $catatan ?? '',
                ':id'      => $id,
            ]);

            // Belum ada stok yang dipotong sebelum penyerahan, jadi pembatalan
            // cukup menandai item. Ini juga mencegah item dibatalkan ikut dicetak.
            if ($status === 'dibatalkan') {
                $pdo->prepare("
                    UPDATE resep_obat
                       SET status_item   = 'dibatalkan',
                           diproses_at   = NOW(),
                           diproses_oleh = :admin
                     WHERE pemeriksaan_id = :pem
                       AND status_item = 'menunggu'
                ")->execute([
                    ':admin' => $adminId,
                    ':pem'   => (int) $req['pemeriksaan_id'],
                ]);
            }

            $pdo->prepare("
                UPDATE inbox
                   SET dibaca_at = COALESCE(dibaca_at, NOW()),
                       aksi_selesai_at = CASE WHEN :status IN ('diserahkan', 'dibatalkan') THEN NOW() ELSE aksi_selesai_at END
                 WHERE tipe = 'permintaan_obat' AND ref_tipe = 'permintaan_obat' AND ref_id = :id
            ")->execute([':status' => $status, ':id' => $id]);
        });

        return ['permintaan_id' => $id, 'status' => $status];
    }

    /**
     * Proses penyerahan obat oleh admin.
     *
     * Item yang dikirim di serahkan_ids akan diserahkan dari stok klinik dan
     * stoknya dipotong saat itu juga. Item lain otomatis menjadi perlu_luar.
     */
    public static function prosesPenyerahan(array $in): array {
        $id      = api_int($in, 'permintaan_id');
        $adminId = profil_id_sesi('admin');
        $catatan = api_nullable_str($in, 'catatan');

        if ($id <= 0) {
            throw new ApiException('Data permintaan resep tidak valid.');
        }
        if ($adminId <= 0) {
            throw new ApiException('Sesi admin tidak valid.', 401);
        }

        $rawIds = $in['serahkan_ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [$rawIds];
        }
        $serahkanIds = [];
        foreach ($rawIds as $raw) {
            $rid = (int) $raw;
            if ($rid > 0) {
                $serahkanIds[$rid] = true;
            }
        }

        return api_transaction(static function (PDO $pdo) use ($id, $adminId, $catatan, $serahkanIds): array {
            $stmt = $pdo->prepare('
                SELECT id, status, pemeriksaan_id
                  FROM permintaan_obat
                 WHERE id = :id
                 FOR UPDATE
            ');
            $stmt->execute([':id' => $id]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new ApiException('Data permintaan resep tidak ditemukan.');
            }
            if (in_array($req['status'], ['diserahkan', 'dibatalkan'], true)) {
                throw new ApiException('Resep ini sudah selesai atau dibatalkan.');
            }

            $stmtItems = $pdo->prepare('
                SELECT id, obat_id, jumlah, status_item, stok_dipotong
                  FROM resep_obat
                 WHERE pemeriksaan_id = :pem
                 ORDER BY id ASC
                 FOR UPDATE
            ');
            $stmtItems->execute([':pem' => (int) $req['pemeriksaan_id']]);
            $items = $stmtItems->fetchAll();

            if ($items === []) {
                throw new ApiException('Resep ini tidak memiliki item obat.');
            }

            $itemIds = array_map(static fn (array $r): int => (int) $r['id'], $items);
            foreach (array_keys($serahkanIds) as $rid) {
                if (!in_array($rid, $itemIds, true)) {
                    throw new ApiException('Ada item resep yang tidak termasuk dalam permintaan ini.');
                }
            }

            $stmtProses = $pdo->prepare('SELECT fn_proses_resep_item(:resep, :serahkan, :admin)');
            foreach ($items as $item) {
                if ($item['status_item'] === 'dibatalkan') {
                    continue;
                }
                $stmtProses->bindValue(':resep', (int) $item['id'], PDO::PARAM_INT);
                $stmtProses->bindValue(':serahkan', isset($serahkanIds[(int) $item['id']]), PDO::PARAM_BOOL);
                $stmtProses->bindValue(':admin', $adminId, PDO::PARAM_INT);
                $stmtProses->execute();
            }

            $pdo->prepare("
                UPDATE permintaan_obat
                   SET status = 'diserahkan',
                       diproses_oleh = :admin,
                       waktu_diserahkan = NOW(),
                       catatan = COALESCE(NULLIF(:catatan, ''), catatan)
                 WHERE id = :id
            ")->execute([
                ':admin'   => $adminId,
                ':catatan' => $catatan ?? '',
                ':id'      => $id,
            ]);

            $pdo->prepare("
                UPDATE inbox
                   SET dibaca_at = COALESCE(dibaca_at, NOW()),
                       aksi_selesai_at = COALESCE(aksi_selesai_at, NOW())
                 WHERE tipe = 'permintaan_obat' AND ref_tipe = 'permintaan_obat' AND ref_id = :id
            ")->execute([':id' => $id]);

            $stmtHitung = $pdo->prepare("
                SELECT
                    COUNT(*) FILTER (WHERE status_item = 'diserahkan')  AS diserahkan,
                    COUNT(*) FILTER (WHERE status_item = 'perlu_luar')  AS perlu_luar
                  FROM resep_obat
                 WHERE pemeriksaan_id = :pem
            ");
            $stmtHitung->execute([':pem' => (int) $req['pemeriksaan_id']]);
            $hitung = $stmtHitung->fetch() ?: ['diserahkan' => 0, 'perlu_luar' => 0];

            return [
                'permintaan_id'   => $id,
                'status'          => 'diserahkan',
                'jumlah_diserahkan' => (int) $hitung['diserahkan'],
                'jumlah_perlu_luar' => (int) $hitung['perlu_luar'],
            ];
        });
    }

    /**
     * Catat bahwa resep luar benar-benar dibuka/dicetak oleh admin.
     */
    public static function catatCetak(int $permintaanId, int $adminId): void {
        if ($permintaanId <= 0 || $adminId <= 0) {
            throw new ApiException('Data cetak resep tidak valid.');
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                SELECT id, pemeriksaan_id
                  FROM permintaan_obat
                 WHERE id = :id
                 FOR UPDATE
            ');
            $stmt->execute([':id' => $permintaanId]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new ApiException('Data permintaan resep tidak ditemukan.');
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM resep_obat
                 WHERE pemeriksaan_id = :pem
                   AND status_item IN ('perlu_luar', 'ditebus_luar')
            ");
            $stmt->execute([':pem' => (int) $req['pemeriksaan_id']]);
            if ((int) $stmt->fetchColumn() <= 0) {
                throw new ApiException('Tidak ada obat luar yang perlu dicetak pada resep ini.');
            }

            $pdo->prepare("
                UPDATE permintaan_obat
                   SET dicetak_at = NOW(),
                       dicetak_oleh = :admin,
                       jumlah_cetak = jumlah_cetak + 1
                 WHERE id = :id
            ")->execute([':admin' => $adminId, ':id' => $permintaanId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
