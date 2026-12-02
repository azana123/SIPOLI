-- =====================================================================
-- TABEL   : resep_obat
-- URUTAN  : tables/12
-- ISI     : item resep (obat katalog maupun obat luar), status penyerahan
-- DEPEND  : tables/04_admin.sql, tables/10_obat.sql, tables/11_pemeriksaan.sql
-- =====================================================================

-- resep_obat (detail obat per pemeriksaan, relasi M:N)
--
-- obat_id NULL berarti obat luar: obat yang tidak ada di katalog klinik dan
-- akan ditebus pasien di apotek luar. Stok klinik TIDAK dipotong saat resep
-- dibuat; stok baru berkurang ketika admin menyerahkan item (lihat
-- features/20_stok_resep.sql).
CREATE TABLE resep_obat (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    pemeriksaan_id  BIGINT       NOT NULL REFERENCES pemeriksaan(id) ON DELETE CASCADE,
    obat_id         BIGINT       REFERENCES obat(id),
    nama_obat_luar  VARCHAR(150),
    satuan_luar     VARCHAR(20),
    jumlah          INT          NOT NULL CHECK (jumlah > 0),
    aturan_pakai    VARCHAR(100),            -- contoh: 3x1 sesudah makan
    status_item     VARCHAR(12)  NOT NULL DEFAULT 'menunggu',
    stok_dipotong   BOOLEAN      NOT NULL DEFAULT FALSE,
    diproses_at     TIMESTAMPTZ,
    diproses_oleh   BIGINT       REFERENCES admin(id),
    CONSTRAINT uq_resep UNIQUE (pemeriksaan_id, obat_id),
    CONSTRAINT chk_resep_status_item CHECK (
        status_item IN ('menunggu', 'diserahkan', 'perlu_luar', 'ditebus_luar', 'dibatalkan')
    ),
    CONSTRAINT chk_resep_sumber CHECK (
        (obat_id IS NOT NULL AND nama_obat_luar IS NULL AND satuan_luar IS NULL)
        OR
        (obat_id IS NULL AND nama_obat_luar IS NOT NULL AND btrim(nama_obat_luar) <> '')
    )
);

CREATE INDEX idx_resep_obat ON resep_obat (obat_id);
CREATE INDEX idx_resep_obat_status ON resep_obat (status_item);
