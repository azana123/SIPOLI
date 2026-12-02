-- =====================================================================
-- FITUR   : Penyerahan resep & pengurangan stok saat obat diserahkan
-- URUTAN  : features/20
-- ISI     : fn_proses_resep_item
-- DEPEND  : tables/12_resep_obat, tables/13_log_stok_obat; features/19_stok_obat_core
-- =====================================================================
--
-- Stok TIDAK lagi berkurang saat dokter menyimpan resep. Dokter boleh
-- meresepkan obat yang stoknya kosong atau bahkan obat yang tidak ada di
-- katalog (obat luar). Admin memilih item mana yang benar-benar diserahkan
-- dari klinik; hanya item itulah yang memotong stok.
--
-- Item yang tidak dicentang admin akan berstatus 'perlu_luar' dan dapat
-- dicetak sebagai resep untuk ditebus di apotek luar.

CREATE OR REPLACE FUNCTION fn_proses_resep_item(
    p_resep_obat_id BIGINT,
    p_serahkan BOOLEAN,
    p_admin_id BIGINT
) RETURNS VARCHAR AS $$
DECLARE
    r resep_obat%ROWTYPE;
    v_status VARCHAR(12);
BEGIN
    SELECT * INTO r
      FROM resep_obat
     WHERE id = p_resep_obat_id
       FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Item resep id=% tidak ditemukan', p_resep_obat_id;
    END IF;

    IF r.status_item = 'dibatalkan' THEN
        RAISE EXCEPTION 'Item resep "%" sudah dibatalkan',
            COALESCE(r.nama_obat_luar, 'obat #' || r.obat_id);
    END IF;

    IF p_serahkan THEN
        IF r.obat_id IS NULL THEN
            RAISE EXCEPTION 'Obat luar "%" tidak dapat diserahkan dari stok klinik',
                r.nama_obat_luar;
        END IF;

        -- Jangan potong dua kali bila item sudah pernah diproses (misalnya
        -- data lama yang stoknya sudah terpotong oleh trigger versi lama).
        IF NOT r.stok_dipotong THEN
            PERFORM fn_ubah_stok(
                r.obat_id, -r.jumlah, r.id, p_admin_id,
                'Penyerahan resep pemeriksaan #' || r.pemeriksaan_id
            );
        END IF;

        UPDATE resep_obat
           SET status_item   = 'diserahkan',
               stok_dipotong = TRUE,
               diproses_at   = NOW(),
               diproses_oleh = p_admin_id
         WHERE id = r.id;

        RETURN 'diserahkan';
    END IF;

    -- Tidak diserahkan dari klinik. Item yang sudah diserahkan atau sudah
    -- ditebus di luar tidak boleh dibalik hanya karena tidak dicentang.
    IF r.status_item IN ('diserahkan', 'ditebus_luar') THEN
        RETURN r.status_item;
    END IF;

    UPDATE resep_obat
       SET status_item   = 'perlu_luar',
           diproses_at   = NOW(),
           diproses_oleh = p_admin_id
     WHERE id = r.id;

    RETURN 'perlu_luar';
END;
$$ LANGUAGE plpgsql;
