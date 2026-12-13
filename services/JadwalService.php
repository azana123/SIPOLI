<?php
declare(strict_types=1);

final class JadwalService {
    public static function create(array $in): array {
        $poliId     = api_int($in, 'poli_id');
        $dokterId   = api_int($in, 'dokter_id') ?: null;
        $tanggal    = api_str($in, 'tanggal');
        $jamMulai   = substr(api_str($in, 'jam_mulai'), 0, 5);
        $jamSelesai = substr(api_str($in, 'jam_selesai'), 0, 5);
        $jumlahSlot = api_int($in, 'jumlah_slot', 0);
        $durasi     = api_int($in, 'durasi_menit', 0);
        $publikasi  = api_bool($in, 'dipublikasi');
        $jumlahHari = api_int($in, 'jumlah_hari', 1);

        if ($poliId <= 0 || $tanggal === '' || $jamMulai === '') {
            throw new ApiException('Poli, tanggal, dan jam mulai wajib diisi.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new ApiException('Format tanggal tidak valid.');
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $jamMulai)) {
            throw new ApiException('Format jam mulai tidak valid.');
        }
        if ($jumlahHari < 1) {
            $jumlahHari = 1;
        }
        if ($jumlahHari > 7) {
            throw new ApiException('Jadwal dapat dibuat maksimal untuk 7 hari berturut-turut.');
        }

        $hasil = api_transaction(static function (PDO $pdo) use (
            $poliId, $dokterId, $tanggal, $jamMulai, $jamSelesai, $jumlahSlot, $durasi, $publikasi, $jumlahHari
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

            $stmtPoli = $pdo->prepare('SELECT nama, butuh_reservasi, durasi_menit FROM poli WHERE id = :id');
            $stmtPoli->execute([':id' => $poliId]);
            $poli = $stmtPoli->fetch();
            if (!$poli) {
                throw new ApiException('Poli tidak ditemukan.');
            }
            $butuhReservasi = (bool) $poli['butuh_reservasi'];

            if ($butuhReservasi && $dokterId === null) {
                throw new ApiException('Jadwal Gigi dan Konseling harus memilih dokter.');
            }

            if ($dokterId !== null) {
                $stmtDokter = $pdo->prepare('SELECT nama FROM dokter WHERE id = :id AND poli_id = :poli');
                $stmtDokter->execute([':id' => $dokterId, ':poli' => $poliId]);
                if ($stmtDokter->fetchColumn() === false) {
                    throw new ApiException('Dokter tidak ditemukan pada poli yang dipilih.');
                }
            }

            $jamTutup = (string) $pdo->query('SELECT fn_jam_tutup()::text')->fetchColumn();

            if ($butuhReservasi) {
                if ($jumlahSlot < 1) {
                    throw new ApiException('Jumlah slot minimal 1.');
                }
                if ($jumlahSlot > 100) {
                    throw new ApiException('Jumlah slot maksimal 100 per blok.');
                }
                if ($durasi <= 0) {
                    $durasi = (int) ($poli['durasi_menit'] ?? 0);
                }
                if ($durasi < 5 || $durasi > 240 || $durasi % 5 !== 0) {
                    throw new ApiException('Durasi per slot harus 5-240 menit dan kelipatan 5.');
                }

                $selesai = self::tambahMenit($jamMulai, $jumlahSlot * $durasi);
                if ($selesai === null) {
                    throw new ApiException('Jam selesai blok melewati tengah malam. Kurangi jumlah slot atau durasi.');
                }
            } else {
                if (!preg_match('/^\d{2}:\d{2}$/', $jamSelesai)) {
                    throw new ApiException('Jam selesai wajib diisi untuk poli walk-in.');
                }
                if ($jamSelesai <= $jamMulai) {
                    throw new ApiException('Jam selesai harus lebih lambat dari jam mulai.');
                }
                $selesai = $jamSelesai;
            }

            if ($selesai > $jamTutup) {
                throw new ApiException(
                    'Jam selesai ' . $selesai . ' melewati jam tutup klinik ' . substr($jamTutup, 0, 5) . '.'
                );
            }

            $stmtCekWaktu = $pdo->prepare("
                SELECT fn_status_efektif_jadwal('buka', CAST(:tanggal AS date), CAST(:selesai AS time))
            ");
            $stmtBuatSlot = $pdo->prepare("
                SELECT fn_buat_slot_harian(
                    CAST(:poli AS smallint), CAST(:dokter AS bigint), CAST(:tanggal AS date),
                    CAST(:mulai AS time), CAST(:jumlah AS integer), CAST(:durasi AS smallint),
                    CAST(:publikasi AS boolean)
                )
            ");
            $stmtBuatWalkin = $pdo->prepare("
                INSERT INTO jadwal (poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, kuota, dipublikasi)
                VALUES (
                    CAST(:poli AS smallint), CAST(:dokter AS bigint), CAST(:tanggal AS date),
                    CAST(:mulai AS time), CAST(:selesai AS time), NULL, CAST(:publikasi AS boolean)
                )
            ");

            $dibuat = [];

            for ($i = 0; $i < $jumlahHari; $i++) {
                $tgl = $mulai->modify('+' . $i . ' days')->format('Y-m-d');

                // Sesi hari ini yang jam selesainya sudah lewat tidak bisa dibuat.
                $stmtCekWaktu->execute([':tanggal' => $tgl, ':selesai' => $selesai]);
                if ($stmtCekWaktu->fetchColumn() === 'selesai') {
                    throw new ApiException(
                        'Jadwal ' . self::tanggalIndo($tgl) . ' tidak bisa dibuat karena waktunya sudah lewat.'
                    );
                }

                try {
                    if ($butuhReservasi) {
                        $stmtBuatSlot->bindValue(':poli', $poliId, PDO::PARAM_INT);
                        $stmtBuatSlot->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                        $stmtBuatSlot->bindValue(':tanggal', $tgl);
                        $stmtBuatSlot->bindValue(':mulai', $jamMulai);
                        $stmtBuatSlot->bindValue(':jumlah', $jumlahSlot, PDO::PARAM_INT);
                        $stmtBuatSlot->bindValue(':durasi', $durasi, PDO::PARAM_INT);
                        $stmtBuatSlot->bindValue(':publikasi', $publikasi, PDO::PARAM_BOOL);
                        $stmtBuatSlot->execute();
                        $jumlah = (int) $stmtBuatSlot->fetchColumn();
                    } else {
                        $stmtBuatWalkin->bindValue(':poli', $poliId, PDO::PARAM_INT);
                        $stmtBuatWalkin->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                        $stmtBuatWalkin->bindValue(':tanggal', $tgl);
                        $stmtBuatWalkin->bindValue(':mulai', $jamMulai);
                        $stmtBuatWalkin->bindValue(':selesai', $selesai);
                        $stmtBuatWalkin->bindValue(':publikasi', $publikasi, PDO::PARAM_BOOL);
                        $stmtBuatWalkin->execute();
                        $jumlah = 1;
                    }
                } catch (PDOException $e) {
                    throw new ApiException(
                        'Jadwal ' . self::tanggalIndo($tgl) . ' gagal dibuat: ' . self::pesanDatabase($e) . '.'
                    );
                }

                $dibuat[] = ['tanggal' => $tgl, 'jumlah' => $jumlah];
            }

            if ($butuhReservasi) {
                $pesan = ($jumlahSlot * $jumlahHari) . ' slot ' . $durasi . ' menit dibuat'
                    . ' untuk ' . $jumlahHari . ' hari (jam ' . $jamMulai . '-' . $selesai . ').';
            } else {
                $pesan = $jumlahHari . ' sesi layanan walk-in dibuat'
                    . ' (jam ' . $jamMulai . '-' . $selesai . ').';
            }

            return [
                'tanggal' => $tanggal,
                'dibuat'  => $dibuat,
                'message' => $pesan,
            ];
        });

        return $hasil;
    }

    public static function update(array $in): array {
        $id         = api_int($in, 'id');
        $poliId     = api_int($in, 'poli_id');
        $dokterId   = api_int($in, 'dokter_id') ?: null;
        $tanggal    = api_str($in, 'tanggal');
        $jamMulai   = substr(api_str($in, 'jam_mulai'), 0, 5);
        $jamSelesai = substr(api_str($in, 'jam_selesai'), 0, 5);
        $status           = api_str($in, 'status', 'buka');
        if (!in_array($status, ['buka', 'penuh', 'tutup'], true)) {
            $status = 'buka';
        }
        $publikasiDiminta = api_bool($in, 'dipublikasi');

        if ($id <= 0 || $poliId <= 0 || $tanggal === '' || $jamMulai === '' || $jamSelesai === '') {
            throw new ApiException('Data jadwal tidak lengkap.');
        }
        if ($jamSelesai <= $jamMulai) {
            throw new ApiException('Jam selesai harus lebih lambat dari jam mulai.');
        }

        api_transaction(static function (PDO $pdo) use (
            $id, $poliId, $dokterId, $tanggal, $jamMulai, $jamSelesai, $status, $publikasiDiminta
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

            $stmtPoli = $pdo->prepare('SELECT butuh_reservasi, durasi_menit FROM poli WHERE id = :id');
            $stmtPoli->execute([':id' => $poliId]);
            $poli = $stmtPoli->fetch();
            if (!$poli) {
                throw new ApiException('Poli tidak ditemukan.');
            }
            if ($poli['butuh_reservasi'] && $dokterId === null) {
                throw new ApiException('Jadwal Gigi dan Konseling harus memilih dokter.');
            }

            if ($dokterId !== null) {
                $stmtDokter = $pdo->prepare('SELECT 1 FROM dokter WHERE id = :id AND poli_id = :poli');
                $stmtDokter->execute([':id' => $dokterId, ':poli' => $poliId]);
                if ($stmtDokter->fetchColumn() === false) {
                    throw new ApiException('Dokter tidak ditemukan pada poli yang dipilih.');
                }
            }

            $jamTutup = (string) $pdo->query('SELECT fn_jam_tutup()::text')->fetchColumn();
            if ($jamSelesai > $jamTutup) {
                throw new ApiException(
                    'Jam selesai ' . $jamSelesai . ' melewati jam tutup klinik ' . substr($jamTutup, 0, 5) . '.'
                );
            }

            if ($poli['butuh_reservasi']) {
                $menit = (int) round((strtotime($jamSelesai) - strtotime($jamMulai)) / 60);
                if ($menit < 5 || $menit > 240 || $menit % 5 !== 0) {
                    throw new ApiException('Durasi slot harus 5-240 menit dan kelipatan 5.');
                }
                $kuota = 1;
            } else {
                $kuota = null;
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

    private static function tambahMenit(string $jam, int $menit): ?string {
        $bagian = explode(':', $jam);
        $total  = ((int) ($bagian[0] ?? 0)) * 60 + ((int) ($bagian[1] ?? 0)) + $menit;
        if ($total > 23 * 60 + 59) {
            return null;
        }
        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    private static function pesanDatabase(PDOException $e): string {
        $raw = $e->getMessage();
        if (str_contains($raw, 'ex_jadwal_poli_bentrok')) {
            return 'poli sudah punya blok jadwal pada rentang waktu tersebut';
        }
        if (str_contains($raw, 'ex_jadwal_dokter_bentrok')) {
            return 'dokter sudah punya jadwal lain pada rentang waktu tersebut';
        }
        if (preg_match('/ERROR:\s*(.+?)(\n|CONTEXT:|$)/s', $raw, $m)) {
            return trim($m[1]);
        }
        return 'terjadi kendala pada data jadwal';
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
