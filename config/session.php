<?php
declare(strict_types=1);

/**
 * Session handler database PostgreSQL.
 *
 * Dipakai agar sesi tidak hilang saat container/hosting restart dan agar
 * invalidasi sesi bisa dilakukan terpusat lewat tabel php_sessions.
 */
final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(
        private PDO $pdo,
        private int $lifetime
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT data
                  FROM php_sessions
                 WHERE id = :id
                   AND last_activity >= NOW() - CAST(:umur AS INTERVAL)
            ");
            $stmt->execute([
                ':id'   => $id,
                ':umur' => max(1, $this->lifetime) . ' seconds',
            ]);
            $data = $stmt->fetchColumn();

            return $data === false ? '' : (string) $data;
        } catch (PDOException $e) {
            error_log('[session-read] ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

            $stmt = $this->pdo->prepare("
                INSERT INTO php_sessions (id, user_id, data, last_activity)
                VALUES (:id, :user_id, :data, NOW())
                ON CONFLICT (id) DO UPDATE
                   SET user_id       = EXCLUDED.user_id,
                       data          = EXCLUDED.data,
                       last_activity = NOW()
            ");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':data', $data);
            $stmt->execute();

            return true;
        } catch (PDOException $e) {
            error_log('[session-write] ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = :id');
            $stmt->execute([':id' => $id]);

            return true;
        } catch (PDOException $e) {
            error_log('[session-destroy] ' . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM php_sessions
                 WHERE last_activity < NOW() - CAST(:umur AS INTERVAL)
            ");
            $stmt->execute([':umur' => max(1, $max_lifetime) . ' seconds']);

            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('[session-gc] ' . $e->getMessage());
            return false;
        }
    }

    public function validateId(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 1
                  FROM php_sessions
                 WHERE id = :id
                   AND last_activity >= NOW() - CAST(:umur AS INTERVAL)
            ");
            $stmt->execute([
                ':id'   => $id,
                ':umur' => max(1, $this->lifetime) . ' seconds',
            ]);

            return $stmt->fetchColumn() !== false;
        } catch (PDOException $e) {
            error_log('[session-validate] ' . $e->getMessage());
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE php_sessions
                   SET last_activity = NOW()
                 WHERE id = :id
            ");
            $stmt->execute([':id' => $id]);

            return true;
        } catch (PDOException $e) {
            error_log('[session-touch] ' . $e->getMessage());
            return false;
        }
    }
}

function app_start_session(PDO $pdo): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $driver      = strtolower(trim((string) (getenv('SESSION_DRIVER') ?: 'database')));
    $lifetime    = max(600, (int) (getenv('SESSION_LIFETIME') ?: 28800));
    $https       = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.lazy_write', '1');
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if ($driver === 'database') {
        session_set_save_handler(new DbSessionHandler($pdo, $lifetime), true);
    }

    session_start();
}
