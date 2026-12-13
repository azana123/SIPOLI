-- =====================================================================
-- SEED    : identitas klinik untuk kop resep
-- URUTAN  : seeds/03
-- ISI     : INSERT pengaturan_klinik
-- DEPEND  : tables/19_pengaturan_klinik.sql
-- =====================================================================

INSERT INTO pengaturan_klinik (kunci, nilai, keterangan) VALUES
    ('nama_klinik',    'Klinik Politeknik Negeri Malang',                            'Nama pada kop resep'),
    ('alamat_klinik',  'Jl. Soekarno Hatta No. 9, Malang, Jawa Timur 65141',         'Alamat pada kop resep'),
    ('telepon_klinik', '(0341) 404424',                                               'Nomor telepon pada kop resep'),
    ('email_klinik',   'klinik@polinema.ac.id',                                       'Email pada kop resep'),
    ('kota_klinik',    'Malang',                                                      'Kota pada tanda tangan resep'),
    ('catatan_klinik', 'Resep ini hanya berlaku untuk obat yang belum diserahkan oleh Klinik.', 'Catatan kaki resep luar'),
    ('jam_tutup',      '20:00',                                                       'Jam tutup layanan untuk semua poli (HH:MM)'),
    ('jeda_antar_blok_menit', '30',                                                   'Jeda minimal saat pergantian dokter pada poli yang perlu reservasi (menit)')
ON CONFLICT (kunci) DO NOTHING;
