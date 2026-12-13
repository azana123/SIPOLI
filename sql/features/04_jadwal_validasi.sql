-- =====================================================================
-- FITUR   : Validasi jadwal, jeda pergantian dokter, status buka/penuh
-- URUTAN  : features/04
-- ISI     : fn_validasi_jadwal, trg_validasi_jadwal, fn_cek_jeda_dokter,
--           trg_cek_jeda_dokter, fn_hitung_status_jadwal, fn_jadwal_kuota_berubah,
--           trg_jadwal_kuota_berubah
-- DEPEND  : tables/02_poli, 05_dokter, 06_jadwal, 08_reservasi, 19_pengaturan_klinik
-- =====================================================================

-- A. Validasi jadwal.
--    - Poli Gigi dan Konseling: satu baris = satu jam pilihan pasien, kuota 1.
--      Dokter wajib dipilih. Durasi 5-240 menit, kelipatan 5, diisi admin.
--    - Poli Umum: satu baris = satu sesi panjang, kuota kosong. Dokter boleh
--      kosong karena pasien bisa dilayani petugas klinik.
--    - Dokter harus berasal dari poli jadwal.
--    - Jam selesai tidak boleh melewati jam tutup klinik.
--    - Kuota tidak boleh di bawah jumlah reservasi aktif.
CREATE OR REPLACE FUNCTION fn_validasi_jadwal() RETURNS TRIGGER AS $$
DECLARE
    v_butuh        BOOLEAN;
    v_poli_dokter  SMALLINT;
    v_terpakai     INT;
    v_menit        INT;
    v_tutup        TIME := fn_jam_tutup();
BEGIN
    SELECT butuh_reservasi INTO v_butuh
      FROM poli WHERE id = NEW.poli_id;

    IF v_butuh AND NEW.dokter_id IS NULL THEN
        RAISE EXCEPTION 'Jadwal ini harus memilih dokter';
    END IF;

    IF v_butuh THEN
        v_menit := EXTRACT(EPOCH FROM (NEW.jam_selesai - NEW.jam_mulai))::int / 60;
        IF v_menit < 5 OR v_menit > 240 OR v_menit % 5 <> 0 THEN
            RAISE EXCEPTION 'Durasi jadwal harus 5-240 menit dan kelipatan 5 (sekarang % menit)', v_menit;
        END IF;
        NEW.kuota := 1;
    ELSE
        NEW.kuota := NULL;
    END IF;

    IF NEW.jam_selesai > v_tutup THEN
        RAISE EXCEPTION 'Jam selesai % melewati jam tutup klinik %', NEW.jam_selesai, v_tutup;
    END IF;

    IF NEW.dokter_id IS NOT NULL THEN
        SELECT poli_id INTO v_poli_dokter FROM dokter WHERE id = NEW.dokter_id;
        IF v_poli_dokter IS DISTINCT FROM NEW.poli_id THEN
            RAISE EXCEPTION 'Dokter (id=%) bukan dokter dari poli jadwal ini', NEW.dokter_id;
        END IF;
    END IF;

    IF TG_OP = 'UPDATE' AND NEW.kuota IS NOT NULL THEN
        SELECT COUNT(*) INTO v_terpakai
          FROM reservasi WHERE jadwal_id = NEW.id AND status <> 'dibatalkan';
        IF NEW.kuota < v_terpakai THEN
            RAISE EXCEPTION 'Kuota (%) tidak boleh di bawah jumlah reservasi aktif (%)',
                NEW.kuota, v_terpakai;
        END IF;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_validasi_jadwal
    BEFORE INSERT OR UPDATE OF poli_id, dokter_id, kuota, jam_mulai, jam_selesai ON jadwal
    FOR EACH ROW EXECUTE FUNCTION fn_validasi_jadwal();

-- B. Jeda saat dokter berganti, hanya di poli yang perlu reservasi.
--    Poli Umum tidak memakai aturan ini: satu sesi utuh dan pasien bisa
--    dilayani petugas klinik, jadi tidak perlu jarak antar sesi.
CREATE OR REPLACE FUNCTION fn_cek_jeda_dokter() RETURNS TRIGGER AS $$
DECLARE
    v_butuh BOOLEAN;
    v_nama  TEXT;
    v_jeda  INT := fn_jeda_antar_blok_menit();
BEGIN
    SELECT butuh_reservasi, nama INTO v_butuh, v_nama FROM poli WHERE id = NEW.poli_id;
    IF v_butuh IS NOT TRUE OR NEW.status = 'tutup' THEN
        RETURN NEW;
    END IF;

    IF EXISTS (
        SELECT 1
          FROM jadwal j
         WHERE j.id <> NEW.id
           AND j.poli_id = NEW.poli_id
           AND j.tanggal = NEW.tanggal
           AND j.status <> 'tutup'
           AND j.dokter_id IS DISTINCT FROM NEW.dokter_id
           AND tsrange(j.tanggal + j.jam_mulai, j.tanggal + j.jam_selesai) &&
               tsrange((NEW.tanggal + NEW.jam_mulai) - make_interval(mins => v_jeda),
                       (NEW.tanggal + NEW.jam_selesai) + make_interval(mins => v_jeda))
    ) THEN
        RAISE EXCEPTION
            'Ganti dokter di % tanggal % harus ada jeda minimal % menit',
            v_nama, NEW.tanggal, v_jeda;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cek_jeda_dokter
    BEFORE INSERT OR UPDATE OF poli_id, dokter_id, tanggal, jam_mulai, jam_selesai, status
    ON jadwal
    FOR EACH ROW EXECUTE FUNCTION fn_cek_jeda_dokter();

-- C. Hitung ulang status buka <-> penuh (status 'tutup' tidak disentuh)
CREATE OR REPLACE FUNCTION fn_hitung_status_jadwal(p_jadwal_id BIGINT) RETURNS VOID AS $$
DECLARE
    v_jadwal   jadwal%ROWTYPE;
    v_terpakai INT;
BEGIN
    SELECT * INTO v_jadwal
      FROM jadwal
     WHERE id = p_jadwal_id
     FOR UPDATE;

    IF NOT FOUND OR v_jadwal.status = 'tutup' THEN
        RETURN;
    END IF;

    IF fn_status_efektif_jadwal(v_jadwal.status, v_jadwal.tanggal, v_jadwal.jam_selesai) = 'selesai' THEN
        RETURN;
    END IF;

    IF v_jadwal.kuota IS NULL THEN
        UPDATE jadwal SET status = 'buka' WHERE id = p_jadwal_id AND status <> 'buka';
        RETURN;
    END IF;

    SELECT COUNT(*) INTO v_terpakai
      FROM reservasi
     WHERE jadwal_id = p_jadwal_id
       AND status <> 'dibatalkan';

    UPDATE jadwal
       SET status = CASE WHEN v_terpakai >= v_jadwal.kuota THEN 'penuh' ELSE 'buka' END
     WHERE id = p_jadwal_id;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_jadwal_kuota_berubah
    AFTER UPDATE OF kuota ON jadwal
    FOR EACH ROW WHEN (NEW.kuota IS DISTINCT FROM OLD.kuota)
    EXECUTE FUNCTION fn_jadwal_kuota_berubah();
