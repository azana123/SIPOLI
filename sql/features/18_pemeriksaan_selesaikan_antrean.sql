-- =====================================================================
-- FITUR   : Submit pemeriksaan -> antrean & reservasi selesai -> panggil berikutnya
-- URUTAN  : features/18
-- ISI     : fn_selesaikan_antrean, trigger trg_selesaikan_antrean
-- DEPEND  : tables/08_reservasi, 09_antrean, 11_pemeriksaan; features/16_antrean_panggil
-- =====================================================================

-- B. Submit pemeriksaan -> antrean & reservasi selesai -> otomatis panggil pasien berikutnya
CREATE OR REPLACE FUNCTION fn_selesaikan_antrean() RETURNS TRIGGER AS $$
DECLARE
    v_reservasi_id BIGINT;
BEGIN
    UPDATE antrean
       SET status = 'selesai',
           waktu_selesai = NOW(),
           dokter_id = COALESCE(dokter_id, NEW.dokter_id)
     WHERE id = NEW.antrean_id
    RETURNING reservasi_id INTO v_reservasi_id;

    IF v_reservasi_id IS NOT NULL THEN
        UPDATE reservasi
           SET status = 'selesai'
         WHERE id = v_reservasi_id;
    END IF;

    IF NEW.dokter_id IS NOT NULL THEN
        PERFORM fn_panggil_antrean_berikutnya(NEW.dokter_id, NEW.tanggal);
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_selesaikan_antrean
    AFTER INSERT ON pemeriksaan
    FOR EACH ROW EXECUTE FUNCTION fn_selesaikan_antrean();