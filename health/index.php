<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    // Mode "throw" membuat kegagalan koneksi bisa ditangkap di sini,
    // bukan di-exit oleh config/database.php.
    define('DB_CONNECT_MODE', 'throw');
    define('APP_SKIP_SESSION', true);
    require_once dirname(__DIR__) . '/config/database.php';

    // Health check harus ikut mengawasi dependency utama aplikasi.
    db()->query('SELECT 1');
    http_response_code(200);
    echo json_encode(['status' => 'ok'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[health] ' . $e->getMessage());
    http_response_code(503);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Database tidak tersedia.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
