-- =====================================================================
-- FITUR   : Reschedule manual & auto-reschedule saat pasien telat
-- URUTAN  : features/12
-- ISI     : fn_reschedule_reservasi, fn_auto_reschedule_reservasi
-- DEPEND  : tables/02_poli, 06_jadwal, 08_reservasi, 15_inbox; features/08_reservasi_validasi
-- =====================================================================

-- Reschedule manual (admin). Tetap maksimal 1x dan hanya ke poli yang sama.
CREATE OR REPLACE FUNCTION fn_reschedule_reservasi(p_reservasi_id BIGINT, p_jadwal_baru_id BIGINT)
RETURNS VOID AS $$
DECLARE
    r          reservasi%ROWTYPE;
    v_poli_lama SMALLINT;
    v_poli_baru SMALLINT;
    v_tgl_baru  DATE;
BEGIN
    SELECT * INTO r FROM reservasi WHERE id = p_reservasi_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Reservasi tidak ditemukan';
    END IF;
    IF r.status NOT IN ('menunggu', 'dikonfirmasi') THEN
        RAISE EXCEPTION 'Reservasi berstatus % tidak dapat di-reschedule', r.status;
    END IF;
    IF r.reschedule_count >= 1 THEN
        RAISE EXCEPTION 'Reschedule hanya dapat dilakukan 1 kali';
    END IF;
    IF p_jadwal_baru_id = r.jadwal_id THEN
        RAISE EXCEPTION 'Jadwal baru sama dengan jadwal sekarang';
    END IF;

    SELECT poli_id INTO v_poli_lama FROM jadwal WHERE id = r.jadwal_id;
    SELECT poli_id, tanggal INTO v_poli_baru, v_tgl_baru FROM jadwal WHERE id = p_jadwal_baru_id;
    IF v_poli_baru IS DISTINCT FROM v_poli_lama THEN
        RAISE EXCEPTION 'Reschedule harus ke jadwal pada poli yang sama';
    END IF;

    -- trigger fn_cek_kuota_reservasi memvalidasi kuota, publikasi, dan jendela
    UPDATE reservasi
       SET jadwal_awal_id        = r.jadwal_id,
           jadwal_id             = p_jadwal_baru_id,
           reschedule_count      = reschedule_count + 1,
           status                = CASE WHEN v_tgl_baru <= fn_today() + 1
                                        THEN 'dikonfirmasi' ELSE 'menunggu' END,
           dikonfirmasi_at       = CASE WHEN v_tgl_baru <= fn_today() + 1 THEN NOW() END,
           konfirmasi_diminta_at = NULL
     WHERE id = r.id;

    UPDATE inbox SET aksi_selesai_at = NOW(), dibaca_at = COALESCE(dibaca_at, NOW())
     WHERE tipe = 'konfirmasi_kehadiran' AND ref_tipe = 'reservasi' AND ref_id = r.id
       AND aksi_selesai_at IS NULL;
END;
$$ LANGUAGE plpgsql;

-- Auto-reschedule saat check-in (dipanggil ReservasiService::checkin).
-- Hasil:
--   'tepat_waktu' -> belum melewati toleransi 30 menit, tidak ada perubahan
--   'dipindah'    -> pindah ke slot kosong paling awal hari ini (poli sama)
--   'hangus'      -> telat kedua / tidak ada slot pengganti -> tidak_hadir
CREATE OR REPLACE FUNCTION fn_auto_reschedule_reservasi(p_reservasi_id BIGINT)
RETURNS TEXT AS $$
DECLARE
    r           reservasi%ROWTYPE;
    v_poli_id   SMALLINT;
    v_tanggal   DATE;
    v_jam       TIME;
    v_now       TIMESTAMP := (NOW() AT TIME ZONE 'Asia/Jakarta');
    v_baru      BIGINT;
BEGIN
    SELECT * INTO r FROM reservasi WHERE id = p_reservasi_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Reservasi tidak ditemukan';
    END IF;
    IF r.status NOT IN ('menunggu', 'dikonfirmasi') THEN
        RAISE EXCEPTION 'Reservasi berstatus % tidak dapat diproses', r.status;
    END IF;

    SELECT j.poli_id, j.tanggal, j.jam_mulai
      INTO v_poli_id, v_tanggal, v_jam
      FROM jadwal j WHERE j.id = r.jadwal_id;

    -- Tepat waktu: masih dalam toleransi 30 menit (atau tanggal masih depan).
    IF v_tanggal > v_now::date
       OR (v_tanggal = v_now::date
           AND v_now < v_tanggal + v_jam + INTERVAL '30 minutes') THEN
        RETURN 'tepat_waktu';
    END IF;

    -- Telat dan sudah pernah dipindah -> hangus.
    IF r.reschedule_count >= 1 THEN
        UPDATE reservasi SET status = 'tidak_hadir' WHERE id = r.id;
        UPDATE antrean SET status = 'batal'
         WHERE reservasi_id = r.id AND status IN ('menunggu', 'diperiksa');
        RETURN 'hangus';
    END IF;

    -- Cari jam kosong paling dekat hari ini di poli yang sama. Dokter tidak
    -- dibedakan: boleh dokter lain. Buffer 5 menit dari sekarang agar jadwal
    -- yang dipilih tidak langsung lewat.
    SELECT j.id INTO v_baru
      FROM jadwal j
      JOIN poli p ON p.id = j.poli_id AND p.butuh_reservasi
     WHERE j.poli_id = v_poli_id
       AND j.tanggal = v_now::date
       AND j.id <> r.jadwal_id
       AND j.dipublikasi
       AND fn_status_efektif_jadwal(j.status, j.tanggal, j.jam_selesai) = 'buka'
       AND j.jam_mulai > (v_now + INTERVAL '5 minutes')::time
       AND (SELECT COUNT(*) FROM reservasi rr
             WHERE rr.jadwal_id = j.id AND rr.status <> 'dibatalkan') < COALESCE(j.kuota, 1)
     ORDER BY j.jam_mulai, j.id
     FOR UPDATE OF j SKIP LOCKED
     LIMIT 1;

    IF v_baru IS NULL THEN
        UPDATE reservasi SET status = 'tidak_hadir' WHERE id = r.id;
        UPDATE antrean SET status = 'batal'
         WHERE reservasi_id = r.id AND status IN ('menunggu', 'diperiksa');
        RETURN 'hangus';
    END IF;

    UPDATE reservasi
       SET jadwal_awal_id        = r.jadwal_id,
           jadwal_id             = v_baru,
           reschedule_count      = 1,
           status                = 'dikonfirmasi',
           dikonfirmasi_at       = NOW(),
           konfirmasi_diminta_at = NULL
     WHERE id = r.id;

    RETURN 'dipindah';
END;
$$ LANGUAGE plpgsql;
