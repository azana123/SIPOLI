<?php
declare(strict_types=1);

final class ReservasiService {
    // ============
    // Aksi admin =
    // ============
    public static function checkin(array $in): array {
        $reservasiId = api_int($in, 'reservasi_id');
        $adminId     = profil_id_sesi('admin') ?: null;
        if ($reservasiId <= 0) {
            throw new ApiException('Reservasi tidak ditemukan.');
        }

        return api_transaction(static function (PDO $pdo) use ($reservasiId, $adminId): array {
            $stmt = $pdo->prepare("
                SELECT r.id, r.pasien_id, r.status, j.poli_id, j.id AS jadwal_id, j.dokter_id, j.tanggal
                  FROM reservasi r
                  JOIN jadwal j ON j.id = r.jadwal_id
                 WHERE r.id = :id
                 FOR UPDATE OF r
            ");
            $stmt->execute([':id' => $reservasiId]);
            $r = $stmt->fetch();
            if (!$r) {
                throw new ApiException('Reservasi tidak ditemukan.');
            }

            // Check-in ulang: cukup kembalikan antrean yang sudah ada.
            if ($r['status'] === 'hadir') {
                $nomor = self::antreanAktif($pdo, $reservasiId);
                return [
                    'reservasi_id' => $reservasiId,
                    'status'       => 'hadir',
                    'hasil'        => 'sudah_checkin',
                    'no_antrean'   => $nomor,
                ];
            }
            if (!in_array($r['status'], ['menunggu', 'dikonfirmasi'], true)) {
                throw new ApiException('Reservasi berstatus ' . $r['status'] . ' tidak dapat di-check-in.');
            }

            // Pasien telat? Pindahkan ke slot kosong hari ini atau hanguskan.
            $stmt = $pdo->prepare('SELECT fn_auto_reschedule_reservasi(:id)');
            $stmt->execute([':id' => $reservasiId]);
            $auto = (string) $stmt->fetchColumn();

            // Status & jadwal bisa berubah setelah auto-reschedule.
            $stmt = $pdo->prepare("
                SELECT r.id, r.pasien_id, r.status, j.poli_id, j.id AS jadwal_id, j.dokter_id, j.tanggal
                  FROM reservasi r
                  JOIN jadwal j ON j.id = r.jadwal_id
                 WHERE r.id = :id
                 FOR UPDATE OF r
            ");
            $stmt->execute([':id' => $reservasiId]);
            $r = $stmt->fetch();

            if ($auto === 'hangus') {
                return [
                    'reservasi_id' => $reservasiId,
                    'status'       => 'tidak_hadir',
                    'hasil'        => 'hangus',
                    'no_antrean'   => null,
                ];
            }

            if ($r['status'] === 'menunggu') {
                // Pasien hadir di klinik: konfirmasi sekaligus.
                $pdo->prepare("
                    UPDATE reservasi SET status = 'dikonfirmasi', dikonfirmasi_at = NOW() WHERE id = :id
                ")->execute([':id' => $reservasiId]);
            } elseif ($r['status'] !== 'dikonfirmasi') {
                throw new ApiException('Reservasi berstatus ' . $r['status'] . ' tidak dapat di-check-in.');
            }

            if ($auto === 'dipindah') {
                // Antrean lama (slot sebelumnya) dibatalkan agar nomor pasien
                // aktif per poli/hari lepas. Reservasi sudah pindah jadwal,
                // sehingga trigger sinkron tidak menghanguskannya.
                $pdo->prepare("
                    UPDATE antrean SET status = 'batal'
                     WHERE status IN ('menunggu', 'diperiksa')
                       AND (reservasi_id = :id
                            OR (pasien_id = :pasien AND poli_id = :poli AND tanggal = :tanggal))
                ")->execute([
                    ':id'       => $reservasiId,
                    ':pasien'   => (int) $r['pasien_id'],
                    ':poli'     => (int) $r['poli_id'],
                    ':tanggal'  => $r['tanggal'],
                ]);
            } else {
                $nomor = self::antreanAktif($pdo, $reservasiId);
                if ($nomor !== null) {
                    $pdo->prepare("
                        UPDATE reservasi SET status = 'hadir' WHERE id = :id AND status = 'dikonfirmasi'
                    ")->execute([':id' => $reservasiId]);
                    return [
                        'reservasi_id' => $reservasiId,
                        'status'       => 'hadir',
                        'hasil'        => 'sudah_checkin',
                        'no_antrean'   => $nomor,
                    ];
                }
            }

            $stmt = $pdo->prepare("
                INSERT INTO antrean (no_antrean, pasien_id, poli_id, jadwal_id, dokter_id, reservasi_id, admin_id)
                VALUES (0, :pasien, :poli, :jadwal, :dokter, :reservasi, :admin)
                RETURNING no_antrean
            ");
            $stmt->bindValue(':pasien', (int) $r['pasien_id'], PDO::PARAM_INT);
            $stmt->bindValue(':poli', (int) $r['poli_id'], PDO::PARAM_INT);
            $stmt->bindValue(':jadwal', (int) $r['jadwal_id'], PDO::PARAM_INT);
            $stmt->bindValue(':dokter', $r['dokter_id'] !== null ? (int) $r['dokter_id'] : null,
                $r['dokter_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':reservasi', $reservasiId, PDO::PARAM_INT);
            $stmt->bindValue(':admin', $adminId, $adminId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->execute();
            $nomor = (int) $stmt->fetchColumn();

            $pdo->prepare("UPDATE reservasi SET status = 'hadir' WHERE id = :id AND status = 'dikonfirmasi'")
                ->execute([':id' => $reservasiId]);

            return [
                'reservasi_id' => $reservasiId,
                'status'       => 'hadir',
                'hasil'        => $auto,
                'no_antrean'   => $nomor,
            ];
        });
    }

    private static function antreanAktif(PDO $pdo, int $reservasiId): ?int {
        $stmt = $pdo->prepare("
            SELECT no_antrean FROM antrean
             WHERE reservasi_id = :id AND status <> 'batal'
             ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([':id' => $reservasiId]);
        $nomor = $stmt->fetchColumn();
        return $nomor === false ? null : (int) $nomor;
    }

    public static function rescheduleAdmin(array $in): array {
        $reservasiId  = api_int($in, 'reservasi_id');
        $jadwalBaruId = api_int($in, 'jadwal_baru_id');
        if ($reservasiId <= 0 || $jadwalBaruId <= 0) {
            throw new ApiException('Reservasi atau jadwal tujuan tidak valid.');
        }

        api_transaction(static function (PDO $pdo) use ($reservasiId, $jadwalBaruId): void {
            $pdo->prepare('SELECT fn_reschedule_reservasi(:id, :jadwal)')
                ->execute([':id' => $reservasiId, ':jadwal' => $jadwalBaruId]);
        });

        return ['reservasi_id' => $reservasiId, 'jadwal_baru_id' => $jadwalBaruId];
    }

    public static function batalAdmin(array $in): array {
        $reservasiId = api_int($in, 'reservasi_id');
        if ($reservasiId <= 0) {
            throw new ApiException('Reservasi tidak ditemukan.');
        }

        api_transaction(static function (PDO $pdo) use ($reservasiId): void {
            $pdo->prepare("
                UPDATE reservasi SET status = 'dibatalkan', alasan_batal = 'admin' WHERE id = :id
            ")->execute([':id' => $reservasiId]);
            $pdo->prepare("
                UPDATE antrean SET status = 'batal'
                 WHERE reservasi_id = :id AND status IN ('menunggu', 'diperiksa')
            ")->execute([':id' => $reservasiId]);
            $pdo->prepare("
                SELECT fn_notif_admin('info', 'Reservasi dibatalkan admin',
                       'Admin membatalkan reservasi #' || :id || '.', 'reservasi', :id)
            ")->execute([':id' => $reservasiId]);
        });

        return ['reservasi_id' => $reservasiId];
    }

    public static function batalWalkin(array $in): array {
        $antreanId = api_int($in, 'antrean_id');
        if ($antreanId <= 0) {
            throw new ApiException('Antrean tidak ditemukan.');
        }

        api_transaction(static function (PDO $pdo) use ($antreanId): void {
            $pdo->prepare("
                UPDATE antrean SET status = 'batal'
                 WHERE id = :id AND status IN ('menunggu', 'diperiksa')
            ")->execute([':id' => $antreanId]);
        });

        return ['antrean_id' => $antreanId];
    }

    // =============
    // Aksi pasien =
    // =============

    public static function buat(array $in): array {
        $pasienId  = profil_id_sesi('pasien');
        $jadwalId  = api_int($in, 'jadwal_id');
        $keluhan   = api_nullable_str($in, 'keluhan');

        if ($pasienId <= 0) {
            throw new ApiException('Profil pasien belum lengkap. Hubungi admin.', 403);
        }
        if ($jadwalId <= 0) {
            throw new ApiException('Jadwal yang dipilih tidak valid.');
        }

        return api_transaction(static function (PDO $pdo) use ($pasienId, $jadwalId, $keluhan): array {
            $stmt = $pdo->prepare("
                INSERT INTO reservasi (pasien_id, jadwal_id, keluhan)
                VALUES (:pasien, :jadwal, :keluhan)
                RETURNING id, no_reservasi, status
            ");
            $stmt->bindValue(':pasien', $pasienId, PDO::PARAM_INT);
            $stmt->bindValue(':jadwal', $jadwalId, PDO::PARAM_INT);
            $stmt->bindValue(':keluhan', $keluhan, $keluhan === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->execute();
            $row = $stmt->fetch();

            return [
                'id'           => (int) $row['id'],
                'no_reservasi' => $row['no_reservasi'],
                'status'       => $row['status'],
            ];
        });
    }

    public static function konfirmasi(array $in): array {
        $pasienId    = profil_id_sesi('pasien');
        $reservasiId = api_int($in, 'reservasi_id');
        $hadir       = api_bool($in, 'hadir');
        $alasan      = api_str($in, 'alasan');
        self::pastikanMilikPasien($reservasiId, $pasienId);

        $hasil = api_transaction(static function (PDO $pdo) use ($reservasiId, $hadir, $alasan): string {
            $stmt = $pdo->prepare('SELECT fn_konfirmasi_reservasi(:id, :hadir)');
            $stmt->bindValue(':id', $reservasiId, PDO::PARAM_INT);
            $stmt->bindValue(':hadir', $hadir, PDO::PARAM_BOOL);
            $stmt->execute();
            $hasilFn = (string) $stmt->fetchColumn();

            // Catat alasan pasien tidak bisa hadir (bersifat final, tanpa reschedule).
            if (!$hadir && $alasan !== '') {
                $pdo->prepare("
                    UPDATE reservasi
                       SET keluhan = concat(COALESCE(keluhan, ''), ' [Alasan tidak hadir: ', :alasan, ']')
                     WHERE id = :id
                ")->execute([':alasan' => $alasan, ':id' => $reservasiId]);
            }

            return $hasilFn;
        });

        return ['reservasi_id' => $reservasiId, 'hasil' => $hasil];
    }

    public static function batalPasien(array $in): array {
        $pasienId    = profil_id_sesi('pasien');
        $reservasiId = api_int($in, 'reservasi_id');
        $alasan      = api_str($in, 'alasan');
        self::pastikanMilikPasien($reservasiId, $pasienId);

        api_transaction(static function (PDO $pdo) use ($reservasiId, $alasan): void {
            $pdo->prepare("
                UPDATE reservasi
                   SET status = 'dibatalkan', alasan_batal = 'pasien',
                       keluhan = CASE WHEN :alasan <> ''
                                 THEN concat(COALESCE(keluhan, ''), ' [Alasan batal: ', :alasan, ']')
                                 ELSE keluhan END
                 WHERE id = :id AND status IN ('menunggu', 'dikonfirmasi')
            ")->execute([':alasan' => $alasan, ':id' => $reservasiId]);
            $pdo->prepare("
                UPDATE antrean SET status = 'batal'
                 WHERE reservasi_id = :id AND status IN ('menunggu', 'diperiksa')
            ")->execute([':id' => $reservasiId]);
            $pdo->prepare("
                SELECT fn_notif_admin('info', 'Reservasi dibatalkan pasien',
                       'Pasien membatalkan reservasi #' || :id || '.', 'reservasi', :id)
            ")->execute([':id' => $reservasiId]);
        });

        return ['reservasi_id' => $reservasiId];
    }

    private static function pastikanMilikPasien(int $reservasiId, int $pasienId): void {
        if ($reservasiId <= 0) {
            throw new ApiException('Reservasi tidak ditemukan.');
        }
        $stmt = db()->prepare('SELECT 1 FROM reservasi WHERE id = :id AND pasien_id = :pid');
        $stmt->execute([':id' => $reservasiId, ':pid' => $pasienId]);
        if (!$stmt->fetchColumn()) {
            throw new ApiException('Reservasi ini bukan milik akun Anda.', 403);
        }
    }
}
