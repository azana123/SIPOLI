<?php
declare(strict_types=1);

final class KonfirmasiService {
    public static function catatRespons(array $in): array {
        $reservasiId = api_int($in, 'reservasi_id');
        $hasil       = api_str($in, 'hasil_konfirmasi', 'hadir');
        $catatan     = api_nullable_str($in, 'catatan_respons');
        if ($reservasiId <= 0) {
            throw new ApiException('Reservasi tidak ditemukan.');
        }

        $hasilFungsi = api_transaction(static function (PDO $pdo) use ($reservasiId, $hasil, $catatan): string {
            $stmt = $pdo->prepare('SELECT fn_konfirmasi_reservasi(:id, :hadir)');
            $stmt->bindValue(':id', $reservasiId, PDO::PARAM_INT);
            $stmt->bindValue(':hadir', $hasil === 'hadir', PDO::PARAM_BOOL);
            $stmt->execute();
            $hasilFn = (string) $stmt->fetchColumn();

            // fn_konfirmasi_reservasi() sengaja tidak membatalkan reservasi yang
            // belum pernah di-reschedule ('perlu_reschedule' dipakai UI pasien).
            // Admin yang mencatat "Tidak Bisa Hadir" harus benar-benar membatalkan.
            if ($hasilFn === 'perlu_reschedule') {
                $pdo->prepare("
                    UPDATE reservasi
                       SET status = 'dibatalkan', alasan_batal = 'pasien'
                     WHERE id = :id AND status IN ('menunggu', 'dikonfirmasi')
                ")->execute([':id' => $reservasiId]);
                $pdo->prepare("
                    UPDATE inbox
                       SET aksi_selesai_at = NOW(), dibaca_at = COALESCE(dibaca_at, NOW())
                     WHERE tipe = 'konfirmasi_kehadiran' AND ref_tipe = 'reservasi'
                       AND ref_id = :id AND aksi_selesai_at IS NULL
                ")->execute([':id' => $reservasiId]);
                $hasilFn = 'dibatalkan';
            }

            if ($catatan !== null) {
                $pdo->prepare("
                    UPDATE reservasi
                       SET keluhan = concat(COALESCE(keluhan, ''), ' [Catatan Konfirmasi: ', :cat, ']')
                     WHERE id = :id
                ")->execute([':cat' => $catatan, ':id' => $reservasiId]);
            }

            return $hasilFn;
        });

        return ['reservasi_id' => $reservasiId, 'hasil' => $hasilFungsi];
    }
}
