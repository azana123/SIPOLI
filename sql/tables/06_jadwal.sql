-- =====================================================================
-- TABEL   : jadwal
-- URUTAN  : tables/06
-- ISI     : tabel jadwal, index idx_jadwal_tanggal, exclusion poli & dokter
-- DEPEND  : tables/02_poli.sql, tables/05_dokter.sql
-- =====================================================================

-- jadwal
-- Satu baris jadwal mewakili satu slot praktik.
--   - Poli yang butuh reservasi (Gigi & Konseling): setiap baris adalah SATU
--     slot dengan kuota 1. Admin menentukan jam mulai, jumlah slot, dan
--     durasi per slot; slot dibuat berurutan sehingga pasien memilih jam
--     yang pasti.
--   - Poli walk-in (Umum): satu baris adalah sesi layanan, kuota NULL.
-- dokter_id wajib diisi untuk Gigi dan Konseling. Untuk Poli Umum boleh
-- kosong karena pasien bisa dilayani petugas klinik, bukan dokter.
CREATE TABLE jadwal (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    poli_id      SMALLINT    NOT NULL REFERENCES poli(id),
    dokter_id    BIGINT      REFERENCES dokter(id) ON DELETE SET NULL,
    tanggal      DATE        NOT NULL,
    jam_mulai    TIME        NOT NULL,
    jam_selesai  TIME        NOT NULL,
    kuota        SMALLINT    CHECK (kuota IS NULL OR kuota > 0),  -- 1 untuk slot, NULL untuk walk-in
    status       VARCHAR(10) NOT NULL DEFAULT 'buka'
                 CHECK (status IN ('buka', 'penuh', 'tutup')),
    dipublikasi  BOOLEAN     NOT NULL DEFAULT FALSE,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_jadwal_jam CHECK (jam_selesai > jam_mulai),
    -- Satu poli hanya boleh punya satu blok pada satu rentang waktu, berapa
    -- pun dokternya (ruang periksa per poli dianggap satu). Antar-poli boleh
    -- tumpang tindih. Kolom jadwal adalah slot, jadi dua slot yang berurutan
    -- (mis. 07:00-07:30 dan 07:30-08:00) tidak dianggap bentrok.
    CONSTRAINT ex_jadwal_poli_bentrok EXCLUDE USING gist (
        poli_id WITH =,
        tsrange(tanggal + jam_mulai, tanggal + jam_selesai) WITH &&
    ) WHERE (status <> 'tutup'),
    -- Selain aturan poli di atas, dokter yang sama tidak boleh punya dua
    -- jadwal yang waktunya beririsan (meskipun di poli berbeda).
    -- Di jam yang sama boleh ada dokter berbeda pada poli berbeda.
    CONSTRAINT uq_jadwal UNIQUE NULLS NOT DISTINCT (poli_id, tanggal, jam_mulai, dokter_id),
    CONSTRAINT ex_jadwal_dokter_bentrok EXCLUDE USING gist (
        dokter_id WITH =,
        tsrange(tanggal + jam_mulai, tanggal + jam_selesai) WITH &&
    ) WHERE (dokter_id IS NOT NULL AND status <> 'tutup')
);

CREATE INDEX idx_jadwal_tanggal ON jadwal (tanggal, poli_id);
