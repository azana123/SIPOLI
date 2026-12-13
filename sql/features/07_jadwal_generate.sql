-- =====================================================================
-- FITUR   : Generate jadwal & slot dari template mingguan
-- URUTAN  : features/07
-- ISI     : fn_buat_slot_harian, fn_generate_jadwal
-- DEPEND  : tables/06_jadwal, 07_jadwal_template, 02_poli, 19_pengaturan_klinik
-- =====================================================================

-- A. Buat SATU blok jadwal untuk poli yang perlu reservasi: tepat
--    p_jumlah_slot jam berurutan sepanjang p_durasi_menit, mulai dari p_mulai.
--    Aturan yang ditegakkan:
--      - poli Gigi dan Konseling wajib punya dokter;
--      - jam selesai tidak melewati jam tutup klinik;
--      - jika dokter berbeda dengan jadwal lain pada poli & tanggal sama,
--        harus ada jeda minimal fn_jeda_antar_blok_menit();
--      - bentrok dokter tetap ditolak oleh exclusion constraint jadwal.
--    Semua atau gagal: bila ada satu konflik, fungsi RAISE dan tidak ada
--    jadwal yang dibuat.
CREATE OR REPLACE FUNCTION fn_buat_slot_harian(
    p_poli_id      SMALLINT,
    p_dokter_id    BIGINT,
    p_tanggal      DATE,
    p_mulai        TIME,
    p_jumlah_slot  INT,
    p_durasi_menit SMALLINT,
    p_publikasi    BOOLEAN DEFAULT TRUE
) RETURNS INT AS $$
DECLARE
    v_nama        TEXT;
    v_butuh       BOOLEAN;
    v_jeda        INT;
    v_tutup       TIME;
    v_selesai     TIME;
    v_mulai_menit INT;
    v_cursor      TIME := p_mulai;
    v_n           INT := 0;
BEGIN
    SELECT nama, butuh_reservasi INTO v_nama, v_butuh
      FROM poli WHERE id = p_poli_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Poli tidak ditemukan';
    END IF;
    IF v_butuh IS NOT TRUE THEN
        RAISE EXCEPTION 'Poli % tidak memakai jadwal per jam', v_nama;
    END IF;
    IF p_dokter_id IS NULL THEN
        RAISE EXCEPTION 'Jadwal % harus memilih dokter', v_nama;
    END IF;
    IF p_jumlah_slot IS NULL OR p_jumlah_slot < 1 THEN
        RAISE EXCEPTION 'Jumlah jam minimal 1';
    END IF;
    IF p_durasi_menit IS NULL
       OR p_durasi_menit < 5 OR p_durasi_menit > 240
       OR p_durasi_menit % 5 <> 0 THEN
        RAISE EXCEPTION 'Durasi setiap jam harus 5-240 menit dan kelipatan 5';
    END IF;

    v_mulai_menit := EXTRACT(EPOCH FROM p_mulai)::int / 60;
    IF v_mulai_menit + (p_jumlah_slot * p_durasi_menit) > 24 * 60 THEN
        RAISE EXCEPTION 'Jam selesai melewati tengah malam';
    END IF;
    v_selesai := p_mulai + make_interval(mins => p_jumlah_slot * p_durasi_menit);

    v_tutup := fn_jam_tutup();
    IF v_selesai > v_tutup THEN
        RAISE EXCEPTION 'Jam selesai % melewati jam tutup klinik %', v_selesai, v_tutup;
    END IF;

    v_jeda := fn_jeda_antar_blok_menit();

    -- Cek sekali untuk seluruh blok, sebelum jam-jadwal disisipkan.
    -- Jeda hanya berlaku jika dokternya berbeda. Jam-jadwal dalam satu blok
    -- memakai dokter yang sama sehingga tidak saling mengganggu.
    IF EXISTS (
        SELECT 1
          FROM jadwal j
         WHERE j.poli_id = p_poli_id
           AND j.tanggal = p_tanggal
           AND j.status <> 'tutup'
           AND j.dokter_id IS DISTINCT FROM p_dokter_id
           AND tsrange(j.tanggal + j.jam_mulai,
                       j.tanggal + j.jam_selesai) &&
               tsrange((p_tanggal + p_mulai) - make_interval(mins => v_jeda),
                       (p_tanggal + v_selesai) + make_interval(mins => v_jeda))
    ) THEN
        RAISE EXCEPTION
            'Ganti dokter di % tanggal % harus ada jeda minimal % menit',
            v_nama, p_tanggal, v_jeda;
    END IF;

    WHILE v_n < p_jumlah_slot LOOP
        INSERT INTO jadwal (poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, kuota, dipublikasi)
        VALUES (p_poli_id, p_dokter_id, p_tanggal, v_cursor,
                v_cursor + make_interval(mins => p_durasi_menit), 1, p_publikasi);
        v_n := v_n + 1;
        v_cursor := v_cursor + make_interval(mins => p_durasi_menit);
    END LOOP;

    RETURN v_n;
END;
$$ LANGUAGE plpgsql;

-- B. Generate jadwal dari template. Jadwal hasil generate belum dipublikasi
--    kecuali diminta. Poli Gigi/Konseling dipecah menjadi jam-jadwal sesuai
--    durasi default poli; Poli Umum tetap satu baris sesi.
CREATE OR REPLACE FUNCTION fn_generate_jadwal(
    p_dari DATE, p_sampai DATE, p_publikasi BOOLEAN DEFAULT FALSE
) RETURNS INT AS $$
DECLARE
    r          RECORD;
    v_n        INT := 0;
    v_nama     TEXT;
    v_butuh    BOOLEAN;
    v_durasi   SMALLINT;
    v_jumlah   INT;
BEGIN
    FOR r IN
        SELECT t.poli_id, t.dokter_id, d::date AS tanggal, t.jam_mulai, t.jam_selesai
          FROM jadwal_template t
          JOIN generate_series(p_dari::timestamp, p_sampai::timestamp, INTERVAL '1 day') d
            ON EXTRACT(ISODOW FROM d) = t.hari
         WHERE t.is_active
         ORDER BY d, t.jam_mulai
    LOOP
        SELECT nama, butuh_reservasi, durasi_menit INTO v_nama, v_butuh, v_durasi
          FROM poli WHERE id = r.poli_id;

        IF v_butuh IS TRUE THEN
            IF r.dokter_id IS NULL THEN
                RAISE EXCEPTION 'Jadwal % tanggal % harus memilih dokter', v_nama, r.tanggal;
            END IF;
            IF v_durasi IS NULL OR v_durasi <= 0 THEN
                RAISE EXCEPTION 'Durasi layanan poli belum diatur';
            END IF;
            v_jumlah := FLOOR(
                EXTRACT(EPOCH FROM (r.jam_selesai - r.jam_mulai)) / 60 / v_durasi
            )::int;
            IF v_jumlah >= 1 THEN
                v_n := v_n + fn_buat_slot_harian(
                    r.poli_id, r.dokter_id, r.tanggal, r.jam_mulai,
                    v_jumlah, v_durasi, p_publikasi
                );
            END IF;
        ELSE
            INSERT INTO jadwal (poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, kuota, dipublikasi)
            VALUES (r.poli_id, r.dokter_id, r.tanggal, r.jam_mulai, r.jam_selesai, NULL, p_publikasi);
            v_n := v_n + 1;
        END IF;
    END LOOP;

    RETURN v_n;
END;
$$ LANGUAGE plpgsql;
