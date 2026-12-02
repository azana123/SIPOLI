-- =====================================================================
-- TABEL   : user_tokens
-- URUTAN  : tables/21
-- ISI     : token verifikasi email & reset password (disimpan sebagai hash)
-- DEPEND  : tables/01_users.sql
-- =====================================================================

-- Token mentah hanya dikirim lewat email. Database menyimpan SHA-256 dari
-- token tersebut, sehingga bocornya isi tabel tidak langsung membocorkan
-- tautan yang masih berlaku.
CREATE TABLE user_tokens (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id     BIGINT       NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    purpose     VARCHAR(20)  NOT NULL
                CHECK (purpose IN ('verifikasi_email', 'reset_password')),
    email       VARCHAR(254),          -- email saat token verifikasi dibuat
    token_hash  CHAR(64)     NOT NULL UNIQUE,
    expires_at  TIMESTAMPTZ  NOT NULL,
    used_at     TIMESTAMPTZ,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_user_tokens_user ON user_tokens (user_id, purpose, created_at DESC);
CREATE INDEX idx_user_tokens_expiry ON user_tokens (expires_at);
