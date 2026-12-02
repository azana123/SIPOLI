-- =====================================================================
-- MIGRASI : Email akun, verifikasi email, dan reset password
-- UNTUK   : Database yang sudah terpasang sebelum fitur email
-- CATATAN : Aman dijalankan ulang. Database baru cukup memakai install.sql.
-- =====================================================================

BEGIN;

ALTER TABLE users ADD COLUMN IF NOT EXISTS email VARCHAR(254);
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMPTZ;

CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_lower
    ON users (LOWER(email))
    WHERE email IS NOT NULL;

CREATE TABLE IF NOT EXISTS user_tokens (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id     BIGINT       NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    purpose     VARCHAR(20)  NOT NULL
                CHECK (purpose IN ('verifikasi_email', 'reset_password')),
    email       VARCHAR(254),
    token_hash  CHAR(64)     NOT NULL UNIQUE,
    expires_at  TIMESTAMPTZ  NOT NULL,
    used_at     TIMESTAMPTZ,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_user_tokens_user
    ON user_tokens (user_id, purpose, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_user_tokens_expiry
    ON user_tokens (expires_at);

-- Signature lama (tanpa email) dibuang agar tidak tertinggal sebagai overload.
DROP FUNCTION IF EXISTS fn_registrasi_pasien(VARCHAR, DATE, VARCHAR, VARCHAR);

CREATE OR REPLACE FUNCTION fn_registrasi_pasien(
    p_nim_nip VARCHAR, p_tanggal_lahir DATE, p_username VARCHAR,
    p_password_hash VARCHAR, p_email VARCHAR
) RETURNS BIGINT AS $$
DECLARE
    c        data_civitas%ROWTYPE;
    v_user   BIGINT;
    v_pasien BIGINT;
    v_email  VARCHAR(254) := LOWER(BTRIM(COALESCE(p_email, '')));
BEGIN
    IF v_email = '' OR LENGTH(v_email) > 254 OR POSITION('@' IN v_email) <= 1 THEN
        RAISE EXCEPTION 'Format email tidak valid';
    END IF;

    SELECT * INTO c
      FROM data_civitas
     WHERE nim_nip = p_nim_nip
       AND tanggal_lahir = p_tanggal_lahir
       AND status_keanggotaan = 'aktif';

    IF NOT FOUND THEN
        RAISE EXCEPTION 'NIM/NIP atau tanggal lahir tidak cocok dengan data civitas akademika';
    END IF;

    SELECT id, user_id INTO v_pasien, v_user
      FROM pasien WHERE nim_nip = c.nim_nip FOR UPDATE;

    IF FOUND AND v_user IS NOT NULL THEN
        RAISE EXCEPTION 'NIM/NIP ini sudah memiliki akun. Silakan login atau hubungi admin';
    END IF;

    INSERT INTO users (username, password_hash, email, role)
    VALUES (p_username, p_password_hash, v_email, 'pasien')
    RETURNING id INTO v_user;

    IF v_pasien IS NULL THEN
        INSERT INTO pasien (user_id, nim_nip, nama, jenis_kelamin, tanggal_lahir, status_civitas)
        VALUES (v_user, c.nim_nip, c.nama, c.jenis_kelamin, c.tanggal_lahir, c.status_civitas)
        RETURNING id INTO v_pasien;
    ELSE
        UPDATE pasien SET user_id = v_user WHERE id = v_pasien;
    END IF;

    RETURN v_pasien;
END;
$$ LANGUAGE plpgsql;

COMMIT;
