<?php
declare(strict_types=1);

final class PemeriksaanService {
    // Form pemeriksaan gigi/konseling memakai nama field khusus poli.
    // Backend menyimpannya dalam satu skema data_pemeriksaan yang sama.
    private const ALIAS_ANAMNESIS = [
        'keluhan_gigi', 'anamnesis_gigi', 'prosedur_gigi',
        'keluhan_konseling', 'anamnesis_konseling',
    ];
    private const ALIAS_DIAGNOSIS = ['diagnosis_gigi', 'diagnosis_konseling'];
    private const ALIAS_TINDAK    = ['tindak_lanjut_gigi', 'saran_medis_konseling'];

    /** Ambil nilai pertama yang terisi dari beberapa nama field. */
    private static function pertama(array $in, string ...$nama): string {
        foreach ($nama as $key) {
            $nilai = api_str($in, $key);
            if ($nilai !== '') {
                return $nilai;
            }
        }
        return '';
    }

    /** Gabungkan semua field yang terisi menjadi satu catatan/anamnesis. */
    private static function gabung(array $in, string ...$nama): string {
        $bagian = [];
        foreach ($nama as $key) {
            $nilai = api_str($in, $key);
            if ($nilai !== '' && !in_array($nilai, $bagian, true)) {
                $bagian[] = $nilai;
            }
        }
        return implode("\n", $bagian);
    }

    public static function draft(array $in): array {
        $antreanId = api_int($in, 'antrean_id');
        if ($antreanId <= 0) {
            throw new ApiException('Antrean tidak ditemukan.');
        }

        $draft = [
            'tensi'             => api_str($in, 'tensi'),
            'suhu'              => api_str($in, 'suhu'),
            'bb'                => api_str($in, 'bb'),
            'hasil_pemeriksaan' => self::gabung($in, 'hasil_pemeriksaan', ...self::ALIAS_ANAMNESIS),
            'diagnosis'         => self::pertama($in, 'diagnosis', ...self::ALIAS_DIAGNOSIS),
            'saran_medis'       => self::pertama($in, 'saran_medis', ...self::ALIAS_TINDAK),
        ];

        // Simpan juga field asli supaya form khusus poli bisa mengisi ulang draf.
        foreach ([...self::ALIAS_ANAMNESIS, ...self::ALIAS_DIAGNOSIS, ...self::ALIAS_TINDAK] as $kunci) {
            $draft[$kunci] = api_str($in, $kunci);
        }

        $_SESSION['draft_pemeriksaan'][$antreanId] = $draft;

        return ['antrean_id' => $antreanId, 'tersimpan' => true];
    }

    public static function selesai(array $in, string $jenisPelayan = 'dokter', ?int $idPelayan = null): array {
        $dokterId  = $jenisPelayan === 'admin' ? null : profil_id_sesi('dokter');
        $adminId   = $jenisPelayan === 'admin' ? ($idPelayan ?: profil_id_sesi('admin')) : null;
        $antreanId = api_int($in, 'antrean_id');
        $tensi     = api_str($in, 'tensi') ?: null;
        $suhu      = api_float($in, 'suhu') ?: null;
        $bb        = api_float($in, 'bb') ?: null;
        $tb        = api_float($in, 'tb') ?: null;
        $anamnesis = self::gabung($in, 'hasil_pemeriksaan', ...self::ALIAS_ANAMNESIS);
        $diagnosa  = self::pertama($in, 'diagnosis', ...self::ALIAS_DIAGNOSIS);
        $tindak    = self::pertama($in, 'saran_medis', ...self::ALIAS_TINDAK) ?: null;

        if ($antreanId <= 0) {
            throw new ApiException('Antrean tidak ditemukan.');
        }
        if ($jenisPelayan === 'admin' && $adminId <= 0) {
            throw new ApiException('Data petugas klinik tidak valid.');
        }
        if ($jenisPelayan !== 'admin' && $dokterId <= 0) {
            throw new ApiException('Data dokter tidak valid.');
        }
        if ($diagnosa === '') {
            throw new ApiException('Diagnosa wajib diisi.');
        }
        if ($suhu !== null && ($suhu < 30 || $suhu > 45)) {
            throw new ApiException('Suhu tubuh harus antara 30 sampai 45 derajat.');
        }

        $resep = self::resepValid($in);

        $pemeriksaanId = api_transaction(static function (PDO $pdo) use (
            $dokterId, $adminId, $antreanId, $tensi, $suhu, $bb, $tb, $anamnesis, $diagnosa, $tindak, $resep
        ): int {
            $stmt = $pdo->prepare("
                SELECT a.id, a.pasien_id, a.poli_id, a.tanggal, r.keluhan AS keluhan_rsv
                FROM antrean a
                LEFT JOIN reservasi r ON r.id = a.reservasi_id
                WHERE a.id = :id FOR UPDATE OF a
            ");
            $stmt->execute([':id' => $antreanId]);
            $antrean = $stmt->fetch();
            if (!$antrean) {
                throw new ApiException('Data antrean pasien tidak ditemukan.');
            }

            $stmtAntrean = $pdo->prepare("
                UPDATE antrean
                   SET status = CASE WHEN status = 'menunggu' THEN 'diperiksa' ELSE status END,
                       dokter_id = COALESCE(dokter_id, :dokter),
                       admin_id = COALESCE(admin_id, :admin),
                       waktu_mulai = COALESCE(waktu_mulai, NOW())
                 WHERE id = :id
            ");
            $stmtAntrean->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtAntrean->bindValue(':admin', $adminId, $adminId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtAntrean->bindValue(':id', $antreanId, PDO::PARAM_INT);
            $stmtAntrean->execute();

            $keluhan = $antrean['keluhan_rsv'] ?: $anamnesis;

            // Bangun data klinis dalam JSONB sesuai poli
            $dataPemeriksaan = [
                'keluhan'         => $keluhan !== '' ? $keluhan : null,
                'diagnosa'        => $diagnosa !== '' ? $diagnosa : null,
                'catatan'         => $anamnesis !== '' ? $anamnesis : null,
                'tindak_lanjut'   => $tindak !== '' ? $tindak : null,
            ];
            // Vital signs hanya untuk poli umum (poli_id = 1)
            if ((int) $antrean['poli_id'] === 1) {
                if ($tensi !== null)    $dataPemeriksaan['tekanan_darah'] = $tensi;
                if ($suhu !== null)     $dataPemeriksaan['suhu'] = $suhu;
                if ($bb !== null)       $dataPemeriksaan['berat_badan'] = $bb;
                if ($tb !== null)       $dataPemeriksaan['tinggi_badan'] = $tb;
            }

            $stmtPem = $pdo->prepare("
                INSERT INTO pemeriksaan (
                    antrean_id, pasien_id, dokter_id, admin_id, poli_id, tanggal,
                    data_pemeriksaan
                ) VALUES (
                    :antrean, :pasien, :dokter, :admin, :poli, :tanggal,
                    :data
                )
                ON CONFLICT (antrean_id) DO UPDATE
                   SET data_pemeriksaan = EXCLUDED.data_pemeriksaan
                RETURNING id
            ");
            $stmtPem->bindValue(':antrean', $antreanId, PDO::PARAM_INT);
            $stmtPem->bindValue(':pasien', (int) $antrean['pasien_id'], PDO::PARAM_INT);
            $stmtPem->bindValue(':dokter', $dokterId, $dokterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtPem->bindValue(':admin', $adminId, $adminId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtPem->bindValue(':poli', (int) $antrean['poli_id'], PDO::PARAM_INT);
            $stmtPem->bindValue(':tanggal', $antrean['tanggal']);
            $stmtPem->bindValue(':data', json_encode($dataPemeriksaan, JSON_UNESCAPED_UNICODE));
            $stmtPem->execute();
            $id = (int) $stmtPem->fetchColumn();
            if ($id <= 0) {
                throw new ApiException('Gagal memperoleh ID rekam medis.');
            }

            if ($resep !== []) {
                // Resep yang sudah diproses admin tidak boleh ditimpa diam-diam.
                $stmtReq = $pdo->prepare("
                    SELECT po.status,
                           EXISTS (
                               SELECT 1 FROM resep_obat ro
                                WHERE ro.pemeriksaan_id = po.pemeriksaan_id
                                  AND (ro.stok_dipotong OR ro.status_item <> 'menunggu')
                           ) AS sudah_diproses
                      FROM permintaan_obat po
                     WHERE po.pemeriksaan_id = :pem
                     FOR UPDATE
                ");
                $stmtReq->execute([':pem' => $id]);
                $req = $stmtReq->fetch();

                if ($req && (
                    (bool) $req['sudah_diproses']
                    || in_array($req['status'], ['diserahkan', 'dibatalkan'], true)
                )) {
                    throw new ApiException(
                        'Resep pada pemeriksaan ini sudah diproses admin sehingga tidak dapat diubah lagi.'
                    );
                }

                // Belum diproses: ganti seluruh item agar simpan ulang tidak
                // menduplikasi obat luar dan perubahan jumlah ikut tersimpan.
                if ($req) {
                    $pdo->prepare('DELETE FROM resep_obat WHERE pemeriksaan_id = :pem')
                        ->execute([':pem' => $id]);
                }

                $stmtResep = $pdo->prepare("
                    INSERT INTO resep_obat (
                        pemeriksaan_id, obat_id, nama_obat_luar, satuan_luar,
                        jumlah, aturan_pakai
                    ) VALUES (
                        :pem, :obat, :nama_luar, :satuan_luar,
                        :jumlah, :aturan
                    )
                ");
                foreach ($resep as $item) {
                    $stmtResep->bindValue(':pem', $id, PDO::PARAM_INT);
                    $stmtResep->bindValue(
                        ':obat',
                        $item['obat_id'] !== null ? (int) $item['obat_id'] : null,
                        $item['obat_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL
                    );
                    $stmtResep->bindValue(':nama_luar', $item['nama_obat_luar']);
                    $stmtResep->bindValue(':satuan_luar', $item['satuan_luar']);
                    $stmtResep->bindValue(':jumlah', (int) $item['jumlah'], PDO::PARAM_INT);
                    $stmtResep->bindValue(':aturan', $item['aturan']);
                    $stmtResep->execute();
                }

                $pdo->prepare("
                    INSERT INTO permintaan_obat (pemeriksaan_id, status, catatan)
                    VALUES (:pem, 'menunggu', :cat)
                    ON CONFLICT (pemeriksaan_id) DO NOTHING
                ")->execute([':pem' => $id, ':cat' => 'Resep dari pemeriksaan #' . $id]);
            }

            return $id;
        });

        unset($_SESSION['draft_pemeriksaan'][$antreanId]);

        return ['pemeriksaan_id' => $pemeriksaanId, 'antrean_id' => $antreanId];
    }

    // Gabungkan array-array obat dari form jadi satu daftar valid.
    // Satu baris form dapat berupa obat katalog (obat_id terisi) atau obat
    // luar (nama_obat_luar terisi). Kedua jenis boleh dicampur.
    private static function resepValid(array $in): array {
        // Input bisa berisi array (banyak obat) maupun string (satu obat).
        // Samakan keduanya jadi array supaya satu resep pun tidak terlewat.
        $obatIds    = isset($in['obat_id']) ? array_values((array) $in['obat_id']) : [];
        $namaLuar   = isset($in['nama_obat_luar']) ? array_values((array) $in['nama_obat_luar']) : [];
        $satuanLuar = isset($in['satuan_luar']) ? array_values((array) $in['satuan_luar']) : [];
        $jumlahs    = isset($in['jumlah']) ? array_values((array) $in['jumlah']) : [];
        $dosis      = isset($in['dosis']) ? array_values((array) $in['dosis']) : [];
        $aturan     = isset($in['aturan']) ? array_values((array) $in['aturan']) : [];
        $catatan    = isset($in['catatan']) ? array_values((array) $in['catatan']) : [];

        $baris = max(
            count($obatIds),
            count($namaLuar),
            count($jumlahs),
            count($dosis),
            count($aturan),
            count($catatan)
        );

        $hasilKatalog = [];
        $hasilLuar    = [];

        for ($i = 0; $i < $baris; $i++) {
            $obatId = (int) ($obatIds[$i] ?? 0);
            $nama   = trim((string) ($namaLuar[$i] ?? ''));
            $jumlah = (int) ($jumlahs[$i] ?? 0);

            if ($jumlah <= 0) {
                continue;
            }
            if ($obatId <= 0 && $nama === '') {
                continue;
            }

            $teks = trim(
                api_str($dosis, (string) $i) .
                (api_str($aturan, (string) $i) !== '' ? ' - ' . api_str($aturan, (string) $i) : '') .
                (api_str($catatan, (string) $i) !== '' ? ' (' . api_str($catatan, (string) $i) . ')' : '')
            );
            $teks = mb_substr($teks, 0, 100);

            if ($obatId > 0) {
                if (isset($hasilKatalog[$obatId])) {
                    $hasilKatalog[$obatId]['jumlah'] += $jumlah;
                } else {
                    $hasilKatalog[$obatId] = [
                        'obat_id'       => $obatId,
                        'nama_obat_luar' => null,
                        'satuan_luar'    => null,
                        'jumlah'         => $jumlah,
                        'aturan'         => $teks !== '' ? $teks : null,
                    ];
                }
                continue;
            }

            $hasilLuar[] = [
                'obat_id'        => null,
                'nama_obat_luar' => mb_substr($nama, 0, 150),
                'satuan_luar'    => mb_substr(trim((string) ($satuanLuar[$i] ?? '')), 0, 20) ?: null,
                'jumlah'         => $jumlah,
                'aturan'         => $teks !== '' ? $teks : null,
            ];
        }

        return array_values(array_merge($hasilKatalog, $hasilLuar));
    }
}
