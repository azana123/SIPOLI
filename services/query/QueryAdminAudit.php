<?php
declare(strict_types=1);

final class QueryAdminAudit {
    /** Kolom klinis yang tidak boleh ditampilkan walau masih tersimpan di baris lama. */
    private const KOLOM_SENSITIF = ['data_pemeriksaan', 'password_hash', 'riwayat_alergi', 'golongan_darah'];

    /** Cache nama referensi agar tidak query berulang untuk id yang sama. */
    private static array $cacheNama = [];

    public static function daftar(array $filter): array {
        return [
            'total' => self::hitung($filter),
            'rows'  => self::ambil($filter),
        ];
    }

    public static function hitung(array $filter): int {
        [$where, $params] = self::where($filter);
        $stmt = db()->prepare("SELECT COUNT(*) FROM audit_log a $where");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,array<string,mixed>> */
    public static function ambil(array $filter): array {
        [$where, $params] = self::where($filter);
        $limit = (int) ($filter['limit'] ?? 500);
        $limit = max(1, min(1000, $limit));

        $stmt = db()->prepare("
            SELECT a.id, a.tabel, a.record_id, a.aksi, a.user_id,
                   array_to_string(a.kolom_berubah, ',') AS kolom_berubah,
                   a.data_lama, a.data_baru, a.created_at,
                   COALESCE(ps.nama, ad.nama, dk.nama, u.username, 'Sistem') AS pelaku,
                   CASE
                       WHEN ps.id IS NOT NULL THEN 'Pasien'
                       WHEN ad.id IS NOT NULL THEN CASE WHEN ad.is_super THEN 'Super Admin' ELSE 'Admin' END
                       WHEN dk.id IS NOT NULL THEN 'Dokter'
                       WHEN u.id IS NOT NULL THEN u.role
                       ELSE 'Sistem'
                   END AS peran_pelaku,
                   CASE a.tabel
                       WHEN 'obat' THEN (SELECT nama_obat FROM obat WHERE id = a.record_id)
                       WHEN 'pasien' THEN (SELECT nama FROM pasien WHERE id = a.record_id)
                       WHEN 'users' THEN (SELECT username FROM users WHERE id = a.record_id)
                       WHEN 'admin' THEN (SELECT nama FROM admin WHERE id = a.record_id)
                       WHEN 'dokter' THEN (SELECT nama FROM dokter WHERE id = a.record_id)
                       WHEN 'pemeriksaan' THEN (
                           SELECT p.nama
                             FROM pemeriksaan pm
                             JOIN pasien p ON p.id = pm.pasien_id
                            WHERE pm.id = a.record_id
                       )
                       WHEN 'resep_obat' THEN (
                           SELECT COALESCE(o.nama_obat, r.nama_obat_luar)
                             FROM resep_obat r
                             LEFT JOIN obat o ON o.id = r.obat_id
                            WHERE r.id = a.record_id
                       )
                   END AS label_data
              FROM audit_log a
              LEFT JOIN users u  ON u.id = a.user_id
              LEFT JOIN pasien ps ON ps.user_id = u.id
              LEFT JOIN admin ad ON ad.user_id = u.id
              LEFT JOIN dokter dk ON dk.user_id = u.id
              $where
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT $limit
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function tabelList(): array {
        return db()->query("SELECT DISTINCT tabel FROM audit_log ORDER BY tabel")->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function aksiList(): array {
        return db()->query("SELECT DISTINCT aksi FROM audit_log ORDER BY aksi")->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function waktuIndo(?string $createdAt): string {
        if ($createdAt === null || $createdAt === '') {
            return '-';
        }
        try {
            $dt = new DateTimeImmutable($createdAt);
            $dt = $dt->setTimezone(new DateTimeZone('Asia/Jakarta'));
            return FormatPasien::tanggalPanjang($dt->format('Y-m-d')) . ', ' . $dt->format('H.i') . ' WIB';
        } catch (Throwable $e) {
            return (string) $createdAt;
        }
    }

    public static function labelAksi(string $aksi): string {
        return match (strtoupper($aksi)) {
            'INSERT' => 'Tambah',
            'UPDATE' => 'Ubah',
            'DELETE' => 'Hapus',
            default  => $aksi,
        };
    }

    public static function labelModul(string $tabel): string {
        return match ($tabel) {
            'users'       => 'Akun Pengguna',
            'pasien'      => 'Pasien',
            'admin'       => 'Admin',
            'dokter'      => 'Dokter',
            'obat'        => 'Obat',
            'pemeriksaan' => 'Pemeriksaan',
            'resep_obat'  => 'Resep Obat',
            default       => ucwords(str_replace('_', ' ', $tabel)),
        };
    }

    public static function labelKolom(string $kolom): string {
        $peta = [
            'nama'               => 'Nama',
            'nama_obat'          => 'Nama Obat',
            'nama_obat_luar'     => 'Nama Obat Luar',
            'kode_obat'          => 'Kode Obat',
            'stok'               => 'Stok',
            'stok_minimum'       => 'Stok Minimum',
            'tanggal_kadaluarsa' => 'Tanggal Kadaluarsa',
            'is_active'          => 'Status Aktif',
            'role'               => 'Role',
            'username'           => 'Username',
            'user_id'            => 'Akun Pengguna',
            'admin_id'           => 'Admin',
            'dicetak_oleh'       => 'Dicetak Oleh',
            'no_hp'              => 'No. HP',
            'nim_nip'            => 'NIM/NIP',
            'status_civitas'     => 'Status Civitas',
            'golongan_darah'     => 'Golongan Darah',
            'riwayat_alergi'     => 'Riwayat Alergi',
            'tanggal_lahir'      => 'Tanggal Lahir',
            'jenis_kelamin'      => 'Jenis Kelamin',
            'status_item'        => 'Status Item',
            'aturan_pakai'       => 'Aturan Pakai',
            'satuan_luar'        => 'Satuan Luar',
            'diproses_oleh'      => 'Diproses Oleh',
            'diproses_at'        => 'Diproses Pada',
            'stok_dipotong'      => 'Stok Dipotong',
            'pemeriksaan_id'     => 'Pemeriksaan',
            'obat_id'            => 'Obat',
            'pasien_id'          => 'Pasien',
            'dokter_id'          => 'Dokter',
            'poli_id'            => 'Poli',
            'tanggal'            => 'Tanggal',
            'jam_mulai'          => 'Jam Mulai',
            'jam_selesai'        => 'Jam Selesai',
            'dipublikasi'        => 'Dipublikasi',
            'kuota'              => 'Kuota',
            'jumlah'             => 'Jumlah',
            'bentuk'             => 'Bentuk',
            'satuan'             => 'Satuan',
            'keterangan'         => 'Keterangan',
            'email'              => 'Email',
            'is_super'           => 'Super Admin',
            'is_verified'        => 'Terverifikasi',
            'email_verified_at'  => 'Waktu Verifikasi',
        ];
        return $peta[$kolom] ?? ucwords(str_replace('_', ' ', $kolom));
    }

    /** @return array<int,string> */
    public static function kolomBerubah(array $row): array {
        $mentah = trim((string) ($row['kolom_berubah'] ?? ''));
        if ($mentah === '') {
            return [];
        }
        $kolom = array_map('trim', explode(',', $mentah));
        return array_values(array_filter($kolom, static function (string $k): bool {
            return $k !== '' && !in_array($k, self::KOLOM_SENSITIF, true);
        }));
    }

    public static function nilaiRingkas(mixed $nilai, int $maks = 90): string {
        if ($nilai === null) {
            return '—';
        }
        if (is_bool($nilai)) {
            return $nilai ? 'Ya' : 'Tidak';
        }
        if (is_array($nilai)) {
            $teks = json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $nilai = $teks === false ? '[...]' : $teks;
        }
        $teks = trim(preg_replace('/\s+/', ' ', (string) $nilai));
        if ($teks === '') {
            return '—';
        }
        if (mb_strlen($teks) > $maks) {
            $teks = mb_substr($teks, 0, $maks - 1) . '…';
        }
        return $teks;
    }

    /**
     * Ringkasan perubahan yang langsung bisa dibaca manusia.
     * Untuk INSERT/DELETE tidak menampilkan diff kolom; label data sudah cukup.
     */
    public static function ringkasPerubahan(array $row): string {
        $aksi = strtoupper((string) ($row['aksi'] ?? ''));
        if ($aksi === 'INSERT') {
            return 'Data ditambahkan';
        }
        if ($aksi === 'DELETE') {
            return 'Data dihapus';
        }

        $kolom = self::kolomBerubah($row);
        if ($kolom === []) {
            return '—';
        }

        $lama = json_decode((string) ($row['data_lama'] ?? 'null'), true);
        $baru = json_decode((string) ($row['data_baru'] ?? 'null'), true);
        $lama = is_array($lama) ? $lama : [];
        $baru = is_array($baru) ? $baru : [];

        // Baris audit lama bisa tersimpan tanpa data_lama/data_baru karena bug
        // trigger. Jangan tampilkan deretan "— → —" yang membingungkan.
        if ($lama === [] && $baru === []) {
            return 'Perubahan tercatat tanpa rincian nilai.';
        }

        $bagian = [];
        foreach ($kolom as $k) {
            $bagian[] = self::labelKolom($k) . ': '
                . self::nilaiTampil($k, $lama[$k] ?? null)
                . ' → ' . self::nilaiTampil($k, $baru[$k] ?? null);
        }
        return implode('; ', $bagian);
    }

    /**
     * Tampilkan nilai kolom. Untuk kolom relasi, ubah id menjadi nama agar
     * laporan mudah dibaca tanpa harus mencari id ke tabel lain.
     */
    private static function nilaiTampil(string $kolom, mixed $nilai): string {
        $nama = self::namaReferensi($kolom, $nilai);
        if ($nama !== null && trim($nama) !== '') {
            return self::nilaiRingkas($nama);
        }
        return self::nilaiRingkas($nilai);
    }

    private static function namaReferensi(string $kolom, mixed $nilai): ?string {
        if ($nilai === null || is_bool($nilai) || is_array($nilai)) {
            return null;
        }
        $teks = trim((string) $nilai);
        if ($teks === '' || !ctype_digit($teks)) {
            return null;
        }

        [$tabel, $label] = match ($kolom) {
            'user_id'      => ['users', 'username'],
            'admin_id',
            'diproses_oleh',
            'dicetak_oleh' => ['admin', 'nama'],
            'dokter_id'    => ['dokter', 'nama'],
            'pasien_id'    => ['pasien', 'nama'],
            'poli_id'      => ['poli', 'nama'],
            'obat_id'      => ['obat', 'nama_obat'],
            default        => [null, null],
        };
        if ($tabel === null || $label === null) {
            return null;
        }

        $kunci = $tabel . ':' . $teks;
        if (array_key_exists($kunci, self::$cacheNama)) {
            return self::$cacheNama[$kunci];
        }

        try {
            $stmt = db()->prepare("SELECT {$label} FROM {$tabel} WHERE id = :id");
            $stmt->execute([':id' => (int) $teks]);
            $hasil = $stmt->fetchColumn();
            return self::$cacheNama[$kunci] = $hasil === false ? null : (string) $hasil;
        } catch (Throwable $e) {
            return self::$cacheNama[$kunci] = null;
        }
    }

    private static function where(array $filter): array {
        $where  = [];
        $params = [];

        $dari = trim((string) ($filter['dari'] ?? ''));
        $sampai = trim((string) ($filter['sampai'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $where[] = "(a.created_at AT TIME ZONE 'Asia/Jakarta')::date >= :dari";
            $params[':dari'] = $dari;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $where[] = "(a.created_at AT TIME ZONE 'Asia/Jakarta')::date <= :sampai";
            $params[':sampai'] = $sampai;
        }

        $tabel = trim((string) ($filter['tabel'] ?? ''));
        if ($tabel !== '') {
            $where[] = 'a.tabel = :tabel';
            $params[':tabel'] = $tabel;
        }

        $aksi = trim((string) ($filter['aksi'] ?? ''));
        if ($aksi !== '') {
            $where[] = 'a.aksi = :aksi';
            $params[':aksi'] = $aksi;
        }

        $userId = (int) ($filter['user_id'] ?? 0);
        if ($userId > 0) {
            $where[] = 'a.user_id = :user_id';
            $params[':user_id'] = $userId;
        }

        return [$where === [] ? '' : 'WHERE ' . implode(' AND ', $where), $params];
    }
}
