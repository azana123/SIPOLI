# Database SIPOLI

## Struktur Folder
```
sql
├── 00_common.sql
├── README.md
├── features
│   ├── 01_autentikasi.sql
│   ├── 02_audit_log.sql
│   ├── 03_notifikasi_admin.sql
│   ├── 04_jadwal_validasi.sql
│   ├── 05_jadwal_ditutup.sql
│   ├── 06_jadwal_penugasan_dokter.sql
│   ├── 07_jadwal_generate.sql
│   ├── 08_reservasi_validasi.sql
│   ├── 09_reservasi_nomor_otomatis.sql
│   ├── 10_reservasi_sinkron_jadwal.sql
│   ├── 11_reservasi_konfirmasi.sql
│   ├── 12_reservasi_reschedule.sql
│   ├── 13_antrean_nomor_otomatis.sql
│   ├── 14_antrean_validasi.sql
│   ├── 15_antrean_sinkron_reservasi.sql
│   ├── 16_antrean_panggil.sql
│   ├── 17_pemeriksaan_validasi.sql
│   ├── 18_pemeriksaan_selesaikan_antrean.sql
│   ├── 19_stok_obat_core.sql
│   ├── 20_stok_resep.sql
│   ├── 21_stok_peringatan.sql
│   ├── 22_permintaan_obat.sql
│   ├── 23_job_reservasi.sql
│   ├── 24_job_antrean.sql
│   ├── 25_job_scheduler.sql
│   ├── 26_views_dashboard.sql
│   ├── 27_validasi_civitas.sql
│   └── 28_laporan_audit.sql
├── install.sql
├── seeds
│   ├── 01_poli.sql
│   ├── 02_data_civitas.sql
│   └── 03_pengaturan_klinik.sql
└── tables
    ├── 01_users.sql
    ├── 02_poli.sql
    ├── 03_pasien.sql
    ├── 04_admin.sql
    ├── 05_dokter.sql
    ├── 06_jadwal.sql
    ├── 07_jadwal_template.sql
    ├── 08_reservasi.sql
    ├── 09_antrean.sql
    ├── 10_obat.sql
    ├── 11_pemeriksaan.sql
    ├── 12_resep_obat.sql
    ├── 13_log_stok_obat.sql
    ├── 14_permintaan_obat.sql
    ├── 15_inbox.sql
    ├── 16_php_sessions.sql
    ├── 17_audit_log.sql
    ├── 18_data_civitas.sql
    ├── 19_pengaturan_klinik.sql
    └── 20_user_tokens.sql
```
## Install
Jalankan install.sql atau paste satu persatu sesuai urutan dibawah

## Urutan eksekusi

| # | File | Isi |
|---|---|---|
| 0 | `00_common.sql` | Extension btree_gist, fn_set_updated_at, fn_today, fn_jam_tutup, fn_jeda_antar_blok_menit, fn_status_efektif_jadwal |
| 1 | `tables/01_users.sql` | users: akun login semua peran, email, status verifikasi email |
| 2 | `tables/02_poli.sql` | poli: Umum, Gigi, Konseling |
| 3 | `tables/03_pasien.sql` | pasien: data pasien civitas akademika |
| 4 | `tables/04_admin.sql` | admin: profil admin |
| 5 | `tables/05_dokter.sql` | dokter: profil dokter & psikolog |
| 6 | `tables/06_jadwal.sql` | jadwal: satu baris = satu jam untuk Gigi/Konseling (dokter wajib), satu sesi untuk Umum (dokter boleh kosong); exclusion poli & dokter |
| 7 | `tables/07_jadwal_template.sql` | jadwal_template: template jadwal mingguan |
| 8 | `tables/08_reservasi.sql` | reservasi: reservasi Gigi & Konseling |
| 9 | `tables/09_antrean.sql` | antrean: antrean semua poli |
| 10 | `tables/10_obat.sql` | obat: inventaris obat |
| 11 | `tables/11_pemeriksaan.sql` | pemeriksaan: rekam medis |
| 12 | `tables/12_resep_obat.sql` | resep_obat: detail obat per pemeriksaan |
| 13 | `tables/13_log_stok_obat.sql` | log_stok_obat: riwayat stok masuk/keluar |
| 14 | `tables/14_permintaan_obat.sql` | permintaan_obat: permintaan penyiapan obat ke apotek |
| 15 | `tables/15_inbox.sql` | inbox: notifikasi in-app |
| 16 | `tables/16_php_sessions.sql` | php_sessions: sesi PHP di database |
| 17 | `tables/17_audit_log.sql` | audit_log: jejak perubahan data penting |
| 18 | `tables/18_data_civitas.sql` | data_civitas: data mockup dari civitas akademika polinema |
| 19 | `tables/19_pengaturan_klinik.sql` | pengaturan_klinik: identitas klinik untuk kop resep |
| 20 | `tables/20_user_tokens.sql` | user_tokens: token verifikasi email & reset password |
| 21 | `features/01_autentikasi.sql` | Autentikasi: lockout login & konsistensi role akun |
| 22 | `features/02_audit_log.sql` | Audit log perubahan data penting |
| 23 | `features/03_notifikasi_admin.sql` | Helper notifikasi ke semua admin aktif |
| 24 | `features/04_jadwal_validasi.sql` | Validasi jadwal (dokter wajib di Gigi/Konseling, durasi 5-240 menit, jam tutup klinik), jeda saat pergantian dokter, hitung status buka/penuh |
| 25 | `features/05_jadwal_ditutup.sql` | Jadwal ditutup: batalkan reservasi aktif + notifikasi pasien |
| 26 | `features/06_jadwal_penugasan_dokter.sql` | Notifikasi ke dokter saat ditugaskan ke jadwal |
| 27 | `features/07_jadwal_generate.sql` | Generate jadwal dari template mingguan & pembuatan jam-jadwal (jumlah jam × durasi, jeda hanya saat dokter berbeda) |
| 28 | `features/08_reservasi_validasi.sql` | Validasi kuota, publikasi, jendela H+1..H+7 (baru) / H..H+7 (pindah), buffer slot, dan transisi status reservasi |
| 29 | `features/09_reservasi_nomor_otomatis.sql` | Nomor reservasi otomatis + auto-konfirmasi bila jadwalnya H+1 |
| 30 | `features/10_reservasi_sinkron_jadwal.sql` | Sinkron status jadwal (buka/penuh) saat reservasi berubah |
| 31 | `features/11_reservasi_konfirmasi.sql` | Konfirmasi kehadiran pasien; "tidak bisa hadir" bersifat final |
| 32 | `features/12_reservasi_reschedule.sql` | Reschedule manual admin (maksimal 1x) & auto-reschedule saat terlambat (jam terdekat, dokter tidak dibedakan) |
| 33 | `features/13_antrean_nomor_otomatis.sql` | Nomor antrean otomatis per poli per hari |
| 34 | `features/14_antrean_validasi.sql` | Validasi pembuatan antrean (walk-in hari H & jam layanan; reservasi mengikuti slot) + guard transisi status |
| 35 | `features/15_antrean_sinkron_reservasi.sql` | Status antrean -> status reservasi (hadir / tidak_hadir) |
| 36 | `features/16_antrean_panggil.sql` | Panggil pasien berikutnya untuk satu dokter |
| 37 | `features/17_pemeriksaan_validasi.sql` | Validasi pemeriksaan (antrean, dokter, data turunan) |
| 38 | `features/18_pemeriksaan_selesaikan_antrean.sql` | Submit pemeriksaan -> antrean & reservasi selesai -> panggil berikutnya |
| 39 | `features/19_stok_obat_core.sql` | Jalur tunggal perubahan stok + tambah stok oleh admin |
| 40 | `features/20_stok_resep.sql` | Pemrosesan penyerahan obat: stok hanya berkurang saat admin menyerahkan item; sisanya menjadi resep luar |
| 41 | `features/21_stok_peringatan.sql` | Peringatan stok minimum & obat hampir kadaluarsa |
| 42 | `features/22_permintaan_obat.sql` | Resep -> permintaan obat + notifikasi admin apotek |
| 43 | `features/23_job_reservasi.sql` | Job: kirim konfirmasi H-1 & batalkan yang tidak konfirmasi |
| 44 | `features/24_job_antrean.sql` | Job: generate antrean (hanya poli non-reservasi) & tutup hari |
| 45 | `features/25_job_scheduler.sql` | Pintu masuk scheduler (fn_job_pagi, fn_job_malam) |
| 46 | `features/26_views_dashboard.sql` | View untuk dashboard, layar antrean, dan daftar slot reservasi H+1..H+7 |
| 47 | `features/27_validasi_civitas.sql` | Validasi pasien apakah termasuk civitas akademika/tidak, termasuk registrasi dengan email |
| 48 | `features/28_laporan_audit.sql` | Stored procedure laporan audit (filter tanggal, modul, aksi) |
| 49 | `seeds/01_poli.sql` | Seed 3 poli (kuota harian & durasi slot) |
| 50 | `seeds/02_data_civitas.sql` | Seed data civitas akademika untuk pencocokan registrasi |
| 51 | `seeds/03_pengaturan_klinik.sql` | Seed identitas klinik, jam tutup, dan jeda pergantian dokter |

Aturan: semua `tables/` dijalankan sebelum `features/` (function SQL dan trigger butuh tabelnya), dan `seeds/` terakhir. Urutan di dalam `features/` sudah disusun menurut dependensi; fitur yang memanggil fitur lain mencantumkannya di baris `DEPEND`.

## Database yang sudah terpasang

`sql/` hanya untuk instalasi baru (fresh install) dan menjadi sumber kebenaran
skema. Database yang sudah berjalan, termasuk Neon, sudah memiliki skema
tersebut; tidak ada folder migrasi terpisah di repository ini. Bila perlu
memasang ulang, buat database baru lalu jalankan `install.sql`.
