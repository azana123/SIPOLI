-- =====================================================================
-- MODUL   : common (extension & fungsi util)
-- URUTAN  : 00
-- ISI     : btree_gist, fn_set_updated_at, fn_today, fn_jam_tutup, fn_jeda_antar_blok_menit, fn_status_efektif_jadwal
-- DEPEND  : -
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS btree_gist;   -- untuk exclusion constraint jadwal dokter

-- Auto-update kolom updated_at
CREATE OR REPLACE FUNCTION fn_set_updated_at() RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at := NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Tanggal hari ini menurut WIB (jangan pakai CURRENT_DATE, server Neon = UTC)
CREATE OR REPLACE FUNCTION fn_today() RETURNS DATE AS $$
    SELECT (NOW() AT TIME ZONE 'Asia/Jakarta')::date;
$$ LANGUAGE sql STABLE;

-- Jam tutup layanan klinik (berlaku untuk semua poli), disimpan di
-- pengaturan_klinik('jam_tutup'). plpgsql dipakai agar body tidak diparse
-- sebelum tabel pengaturan_klinik dibuat saat install fresh.
CREATE OR REPLACE FUNCTION fn_jam_tutup() RETURNS TIME AS $$
DECLARE
    v_nilai TEXT;
BEGIN
    SELECT nilai INTO v_nilai FROM pengaturan_klinik WHERE kunci = 'jam_tutup';
    IF v_nilai IS NULL OR btrim(v_nilai) = '' THEN
        RETURN TIME '20:00';
    END IF;
    RETURN v_nilai::time;
EXCEPTION
    WHEN undefined_table THEN
        RETURN TIME '20:00';
END;
$$ LANGUAGE plpgsql STABLE;

-- Jeda minimal (menit) antar blok jadwal pada poli & tanggal yang sama.
-- Default 30 menit. Berlaku di dalam satu poli; antar-poli boleh rapat.
CREATE OR REPLACE FUNCTION fn_jeda_antar_blok_menit() RETURNS INT AS $$
DECLARE
    v_nilai TEXT;
BEGIN
    SELECT nilai INTO v_nilai FROM pengaturan_klinik WHERE kunci = 'jeda_antar_blok_menit';
    RETURN COALESCE(NULLIF(btrim(v_nilai), '')::int, 30);
EXCEPTION
    WHEN undefined_table THEN
        RETURN 30;
    WHEN invalid_text_representation THEN
        RETURN 30;
END;
$$ LANGUAGE plpgsql STABLE;

-- Status jadwal yang ditampilkan: keputusan admin ('tutup') tetap menang.
-- Sesi yang sudah lewat (tanggal kemarin atau jam_selesai sudah tercapai)
-- dianggap 'selesai'. Kolom jadwal.status TIDAK diubah, agar tidak memicu
-- trg_jadwal_ditutup yang membatalkan reservasi dan mengirim notifikasi.
CREATE OR REPLACE FUNCTION fn_status_efektif_jadwal(
    p_status      VARCHAR,
    p_tanggal     DATE,
    p_jam_selesai TIME
) RETURNS VARCHAR AS $$
    SELECT CASE
        WHEN p_status = 'tutup' THEN 'tutup'
        WHEN p_tanggal < fn_today()
          OR (p_tanggal = fn_today()
              AND (NOW() AT TIME ZONE 'Asia/Jakarta')::time >= p_jam_selesai)
        THEN 'selesai'
        ELSE p_status
    END;
$$ LANGUAGE sql STABLE;

-- Versi praktis bila yang diketahui hanya id jadwal.
-- plpgsql dipakai agar body tidak diparse saat 00_common.sql dijalankan
-- sebelum tabel jadwal dibuat (install fresh).
CREATE OR REPLACE FUNCTION fn_status_efektif_jadwal(p_jadwal_id BIGINT) RETURNS VARCHAR AS $$
DECLARE
    v_status      VARCHAR(10);
    v_tanggal     DATE;
    v_jam_selesai TIME;
BEGIN
    SELECT j.status, j.tanggal, j.jam_selesai
      INTO v_status, v_tanggal, v_jam_selesai
      FROM jadwal j
     WHERE j.id = p_jadwal_id;

    IF NOT FOUND THEN
        RETURN NULL;
    END IF;

    RETURN fn_status_efektif_jadwal(v_status, v_tanggal, v_jam_selesai);
END;
$$ LANGUAGE plpgsql STABLE;

