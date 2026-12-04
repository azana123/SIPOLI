<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$host    = getenv('DB_HOST') ?: 'localhost';
$port    = getenv('DB_PORT') ?: '5432';
$db      = getenv('DB_NAME') ?: 'db_sipoli';
$user    = getenv('DB_USER') ?: 'postgres';
$pass    = getenv('DB_PASSWORD') ?: 'postgres';
$sslmode = getenv('DB_SSLMODE') ?: 'prefer';

if (getenv('APP_ENV') === 'production' && (!getenv('DB_HOST') || !getenv('DB_PASSWORD'))) {
    error_log('Konfigurasi database production belum lengkap (DB_HOST / DB_PASSWORD).');
    if (defined('DB_CONNECT_MODE') && DB_CONNECT_MODE === 'throw') {
        throw new RuntimeException('Konfigurasi database production belum lengkap.');
    }
    http_response_code(500);
    exit('Konfigurasi sistem belum lengkap.');
}

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => true,
    PDO::ATTR_PERSISTENT         => false,
];


$dsn = "pgsql:host=$host;port=$port;dbname=$db;sslmode=$sslmode;connect_timeout=10";

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    if (defined('DB_CONNECT_MODE') && DB_CONNECT_MODE === 'throw') {
        throw $e;
    }
    http_response_code(500);
    exit('Database connection failed.');
}

// Akses koneksi yang sama dari service, tanpa harus mengulang global $pdo
if (!function_exists('db')) {
    function db(): PDO
    {
        global $pdo;
        return $pdo;
    }
}

// Mulai sesi setelah PDO siap. Default production: simpan sesi di database
// (SESSION_DRIVER=database). Set SESSION_DRIVER=file untuk pengembangan lokal.
if (!defined('APP_SKIP_SESSION')) {
    require_once __DIR__ . '/session.php';
    app_start_session($pdo);
}
