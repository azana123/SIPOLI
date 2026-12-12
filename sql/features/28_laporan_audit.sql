-- =====================================================================
-- FITUR   : Laporan audit log (stored procedure)
-- URUTAN  : features/28
-- ISI     : sp_laporan_audit
-- DEPEND  : tables/17_audit_log, tables/01_users, tables/03_pasien,
--           tables/04_admin, tables/05_dokter, tables/10_obat,
--           tables/11_pemeriksaan, tables/12_resep_obat
-- =====================================================================

-- Mengambil baris audit untuk halaman daftar & cetak.
-- Filter tanggal memakai zona Asia/Jakarta agar sama dengan tampilan pasien/admin.
-- Hasil dikembalikan sebagai JSONB agar satu CALL cukup untuk total + baris.
-- data_lama/data_baru sengaja dikirim sebagai TEXT agar tetap bisa
-- diproses json_decode() oleh QueryAdminAudit::ringkasPerubahan().
CREATE OR REPLACE PROCEDURE sp_laporan_audit(
    p_dari   DATE,
    p_sampai DATE,
    p_tabel  VARCHAR,
    p_aksi   VARCHAR,
    p_limit  INT,
    OUT p_total BIGINT,
    OUT p_rows  JSONB
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_limit INT := LEAST(GREATEST(COALESCE(p_limit, 200), 1), 1000);
BEGIN
    SELECT COUNT(*)
      INTO p_total
      FROM audit_log a
     WHERE (p_dari   IS NULL OR (a.created_at AT TIME ZONE 'Asia/Jakarta')::date >= p_dari)
       AND (p_sampai IS NULL OR (a.created_at AT TIME ZONE 'Asia/Jakarta')::date <= p_sampai)
       AND (p_tabel  IS NULL OR a.tabel = p_tabel)
       AND (p_aksi   IS NULL OR a.aksi = p_aksi);

    SELECT COALESCE(
               jsonb_agg(to_jsonb(t) ORDER BY t.created_at DESC, t.id DESC),
               '[]'::jsonb
           )
      INTO p_rows
      FROM (
            SELECT a.id, a.tabel, a.record_id, a.aksi, a.user_id,
                   array_to_string(a.kolom_berubah, ',') AS kolom_berubah,
                   a.data_lama::text AS data_lama,
                   a.data_baru::text AS data_baru,
                   a.created_at,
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
             WHERE (p_dari   IS NULL OR (a.created_at AT TIME ZONE 'Asia/Jakarta')::date >= p_dari)
               AND (p_sampai IS NULL OR (a.created_at AT TIME ZONE 'Asia/Jakarta')::date <= p_sampai)
               AND (p_tabel  IS NULL OR a.tabel = p_tabel)
               AND (p_aksi   IS NULL OR a.aksi = p_aksi)
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT v_limit
           ) t;
END;
$$;
