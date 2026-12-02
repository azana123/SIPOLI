<?php
declare(strict_types=1);

/**
 * Token sekali pakai untuk verifikasi email dan reset password.
 *
 * Token mentah (64 karakter hex) hanya dikirim ke pengguna lewat email.
 * Database menyimpan hash SHA-256-nya di tabel user_tokens.
 */
final class EmailTokenService
{
    public const VERIFIKASI_EMAIL = 'verifikasi_email';
    public const RESET_PASSWORD   = 'reset_password';

    private const PURPOSES = [self::VERIFIKASI_EMAIL, self::RESET_PASSWORD];

    public static function issue(
        int $userId,
        string $purpose,
        int $ttlSeconds,
        ?string $email = null
    ): string {
        self::pastikanPurpose($purpose);

        $raw     = bin2hex(random_bytes(32));
        $hash    = hash('sha256', $raw);
        $expires = date('Y-m-d H:i:sP', time() + max(60, $ttlSeconds));

        $pdo = db();

        // Kirim ulang membatalkan token lama yang belum dipakai.
        $pdo->prepare(
            'UPDATE user_tokens
                SET used_at = NOW()
              WHERE user_id = :id AND purpose = :purpose AND used_at IS NULL'
        )->execute([
            ':id'      => $userId,
            ':purpose' => $purpose,
        ]);

        $stmt = $pdo->prepare(
            'INSERT INTO user_tokens (user_id, purpose, email, token_hash, expires_at)
             VALUES (:id, :purpose, :email, :hash, :expires)'
        );
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':purpose', $purpose);
        $stmt->bindValue(':email', $email, $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':hash', $hash);
        $stmt->bindValue(':expires', $expires);
        $stmt->execute();

        return $raw;
    }

    /**
     * Cek token tanpa menghabiskannya (dipakai halaman GET sebelum menampilkan form).
     *
     * @return array{user_id:int,email:?string}|null
     */
    public static function findValid(string $raw, string $purpose): ?array
    {
        self::pastikanPurpose($purpose);
        if (!self::formatTokenValid($raw)) {
            return null;
        }

        $stmt = db()->prepare(
            'SELECT user_id, email
               FROM user_tokens
              WHERE token_hash = :hash
                AND purpose = :purpose
                AND used_at IS NULL
                AND expires_at > NOW()
              LIMIT 1'
        );
        $stmt->execute([
            ':hash'    => hash('sha256', $raw),
            ':purpose' => $purpose,
        ]);

        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'email'   => $row['email'] !== null ? (string) $row['email'] : null,
        ];
    }

    /**
     * Habiskan token secara atomik. Null berarti token tidak valid/kedaluwarsa.
     *
     * @return array{user_id:int,email:?string}|null
     */
    public static function consume(string $raw, string $purpose): ?array
    {
        self::pastikanPurpose($purpose);
        if (!self::formatTokenValid($raw)) {
            return null;
        }

        $stmt = db()->prepare(
            'UPDATE user_tokens
                SET used_at = NOW()
              WHERE token_hash = :hash
                AND purpose = :purpose
                AND used_at IS NULL
                AND expires_at > NOW()
              RETURNING user_id, email'
        );
        $stmt->execute([
            ':hash'    => hash('sha256', $raw),
            ':purpose' => $purpose,
        ]);

        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'email'   => $row['email'] !== null ? (string) $row['email'] : null,
        ];
    }

    public static function bolehKirimUlang(int $userId, string $purpose, int $seconds = 300): bool
    {
        self::pastikanPurpose($purpose);

        $cutoff = date('Y-m-d H:i:sP', time() - max(0, $seconds));
        $stmt   = db()->prepare(
            'SELECT 1
               FROM user_tokens
              WHERE user_id = :id
                AND purpose = :purpose
                AND created_at > :cutoff
              LIMIT 1'
        );
        $stmt->execute([
            ':id'      => $userId,
            ':purpose' => $purpose,
            ':cutoff'  => $cutoff,
        ]);

        return $stmt->fetchColumn() === false;
    }

    private static function formatTokenValid(string $raw): bool
    {
        return $raw !== '' && preg_match('/^[a-f0-9]{64}$/i', $raw) === 1;
    }

    private static function pastikanPurpose(string $purpose): void
    {
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new InvalidArgumentException('Jenis token tidak dikenal.');
        }
    }
}
