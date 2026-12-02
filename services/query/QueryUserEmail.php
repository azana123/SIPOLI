<?php
declare(strict_types=1);

final class QueryUserEmail {
    public static function status(array $params) {
        $stmt = db()->prepare("
            SELECT email, email_verified_at
            FROM users
            WHERE id = :id
        ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function aktifByEmail(array $params) {
        $stmt = db()->prepare("
            SELECT id, username, email, role
            FROM users
            WHERE LOWER(email) = LOWER(:email)
              AND email IS NOT NULL
              AND is_active = TRUE
            LIMIT 1
        ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function tandaiTerverifikasi(array $params) {
        $stmt = db()->prepare("
            UPDATE users
               SET email_verified_at = NOW()
             WHERE id = :id
               AND email IS NOT NULL
               AND LOWER(email) = LOWER(:email)
            RETURNING id
        ");
        $stmt->execute($params);
        return $stmt;
    }

    public static function aturUlangPassword(array $params) {
        $stmt = db()->prepare("
            UPDATE users
               SET password_hash = :hash,
                   failed_login_count = 0,
                   locked_until = NULL,
                   must_change_password = FALSE
             WHERE id = :id
        ");
        $stmt->execute($params);
        return $stmt;
    }
}
