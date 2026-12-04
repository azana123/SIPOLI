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
        $jumlahHari = api_int($in, 'jumlah_hari', 1);

        if ($poliId <= 0 || $tanggal === '' || $jamMulai === '' || $jamSelesai === '') {
            throw new ApiException('Poli, tanggal, jam mulai, dan jam selesai wajib diisi.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new ApiException('Format tanggal tidak valid.');
        }
        if ($jamSelesai <= $jamMulai) {
            throw new ApiException('Jam selesai harus lebih lambat dari jam mulai.');
        }
        if ($jumlahHari < 1) {
            $jumlahHari = 1;
        }
        if ($jumlahHari > 7) {
            throw new ApiException('Jadwal dapat dibuat maksimal untuk 7 hari berturut-turut.');
        }

        $hasil = api_transaction(static function (PDO $pdo) use (
            $poliId, $dokterId, $tanggal, $jamMulai, $jamSelesai, $kuota, $publikasi, $jumlahHari
        ): array {
            $today   = (string) $pdo->query('SELECT fn_today()::text')->fetchColumn();
            $maxDate = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');

            if ($tanggal < $today) {
                throw new ApiException('Tanggal mulai tidak boleh sebelum hari ini.');
            }
            if ($tanggal > $maxDate) {
                throw new ApiException('Jadwal hanya dapat dibuat sampai ' . self::tanggalIndo($maxDate) . ' (H+7).');
            }

            $mulai        = new DateTimeImmutable($tanggal);
            $sisaHari     = (int) $mulai->diff(new DateTimeImmutable($maxDate))->days + 1;
            $maksimalHari = min(7, $sisaHari);
            if ($jumlahHari > $maksimalHari) {
                throw new ApiException(
                    'Rentang jadwal melebihi batas H+7. Mulai ' . self::tanggalIndo($tanggal)
                    . ' maksimal ' . $maksimalHari . ' hari (s.d. ' . self::tanggalIndo($maxDate) . ').'
                );
            }

            $namaDokter = '';
            if ($dokterId !== null) {
                $stmtDokter = $pdo->prepare('SELECT nama FROM dokter WHERE id = :id');
                $stmtDokter->execute([':id' => $dokterId]);
                $namaDokter = (string) ($stmtDokter->fetchColumn() ?: '');
                if ($namaDokter === '') {
                    throw new ApiException('Dokter tidak ditemukan.');
                }
            }

            $stmtCekWaktu = $pdo->prepare("
                SELECT fn_status_efektif_jadwal('buka', CAST(:tanggal AS date), CAST(:selesai AS time))
            ");
            $stmtCekJadwal = $pdo->prepare("
                SELECT 1
                  FROM jadwal
                 WHERE poli_id = :poli
                   AND tanggal = :tanggal
                   AND jam_mulai = CAST(:mulai AS time)
                 LIMIT 1
            ");
            $stmtCekDokter = $pdo->prepare("
                SELECT j.jam_mulai::text AS jam_mulai, j.jam_selesai::text AS jam_selesai
                  FROM jadwal j
                 WHERE j.dokter_id = :dokter
                   AND j.tanggal = :tanggal
                   AND j.status <> 'tutup'
                   AND j.jam_mulai < CAST(:selesai AS time)
                   AND j.jam_selesai > CAST(:mulai AS time)
                 LIMIT 1
            ");
            $stmtInsert = $pdo->prepare("
                INSERT INTO jadwal (poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, kuota, dipublikasi)
                VALUES (:poli, :dokter, :tanggal, :mulai, :selesai, :kuota, :publikasi)
                ON CONFLICT DO NOTHING
                RETURNING id
            ");

            $dibuat   = [];
            $dilewati = [];

            for ($i = 0; $i < $jumlahHari; $i++) {
                $tgl = $mulai->modify('+' . $i . ' days')->format('Y-m-d');

                // Sesi hari ini yang jam selesainya sudah lewat tidak bisa dibuat.
                $stmtCekWaktu->execute([':tanggal' => $tgl, ':selesai' => $jamSelesai]);
                if ($stmtCekWaktu->fetchColumn() === 'selesai') {
                    $dilewati[] = [
                        'tanggal' => $tgl,
                        'alasan'  => self::tanggalIndo($tgl) . ' waktunya sudah lewat.',
                    ];
                    continue;
                }

                $stmtCekJadwal->execute([
                    ':poli'    => $poliId,
                    ':tanggal' => $tgl,
                    ':mulai'   => $jamMulai,
                ]);
                if ($stmtCekJadwal->fetchColumn() !== false) {
                    $dilewati[] = [
                        'tanggal' => $tgl,
                        'alasan'  => self::tanggalIndo($tgl) . ' sudah ada jadwal pada jam tersebut.',
                    ];
                    continue;
                }

                if ($dokterId !== null) {
                    $stmtCekDokter->execute([
                        ':dokter'  => $dokterId,
                        ':tanggal' => $tgl,
                        ':mulai'   => $jamMulai,
                        ':selesai' => $jamSelesai,
                    ]);
                    $bentrok = $stmtCekDokter->fetch();
                    if ($bentrok) {
                        $dilewati[] = [
                            'tanggal' => $tgl,
                            'alasan'  => self::tanggalIndo($tgl) . ' untuk dokter ' . $namaDokter
                                . ' sudah ada jadwal pukul ' . FormatPasien::jam($bentrok['jam_mulai'])
                                . '–' . FormatPasien::jam($bentrok['jam_selesai']) . '.',
                        ];
                        continue;
                    }
                }

                $stmtInsert->bindValue(':poli', $poliId, PDO::PARAM_INT);
                $stmtInsert->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $stmtInsert->bindValue(':tanggal', $tgl);
                $stmtInsert->bindValue(':mulai', $jamMulai);
                $stmtInsert->bindValue(':selesai', $jamSelesai);
                $stmtInsert->bindValue(':kuota', $kuota, $kuota === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                $stmtInsert->bindValue(':publikasi', $publikasi, PDO::PARAM_BOOL);
                $stmtInsert->execute();
                $id = $stmtInsert->fetchColumn();

                if ($id === false) {
                    // Bisa terjadi bila ada request lain yang menyisipkan jadwal
                    // setelah pengecekan konflik di atas.
                    $dilewati[] = [
                        'tanggal' => $tgl,
                        'alasan'  => self::tanggalIndo($tgl) . ' bentrok dengan jadwal lain.',
                    ];
                    continue;
                }

                $dibuat[] = ['id' => (int) $id, 'tanggal' => $tgl];
            }

            if ($dibuat === []) {
                throw new ApiException(
                    'Tidak ada jadwal yang dibuat. ' . implode(' ', array_column($dilewati, 'alasan'))
                );
            }

            $pesan = count($dibuat) . ' jadwal dibuat.';
            if ($dilewati !== []) {
                $pesan .= ' ' . count($dilewati) . ' dilewati: ' . implode(' ', array_column($dilewati, 'alasan'));
            }

            return [
                'id'       => $dibuat[0]['id'],
                'tanggal'  => $tanggal,
                'dibuat'   => $dibuat,
                'dilewati' => $dilewati,
                'message'  => $pesan,
            ];
        });

        return $hasil;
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

    private static function tanggalIndo(string $tanggal): string {
        $bulan = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];
        $ts = strtotime($tanggal);
        if ($ts === false) {
            return $tanggal;
        }
        return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}
