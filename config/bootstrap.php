<?php
declare(strict_types=1);

(static function (): void {
    $file = __DIR__ . '/../.env';
    if (!is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim(trim($value), "\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv("$key=$value");
        }
    }
})();

// 2. Zona waktu tampilan. DB menyimpan TIMESTAMPTZ (UTC) dan PDO mengembalikannya
//    apa adanya; tanpa ini date()/strtotime() menampilkan jam UTC meski dilabeli WIB.
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Jakarta');

// 3. Header keamanan dasar. CSP sengaja tidak dipasang karena halaman masih
//    memakai banyak script/style inline; aktifkan setelah itu dibereskan.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// 4. Detail error hanya untuk development; di production cukup masuk log.
if ((getenv('APP_ENV') ?: 'development') === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}
ini_set('log_errors', '1');

// 5. BASE_URL: kosong jika aplikasi ada di root domain (php -S, hosting).
//    Jika dijalankan dari subfolder (mis. XAMPP: http://localhost/SIPOLI), isi
//    APP_BASE_URL=/SIPOLI di .env.
if (!defined('BASE_URL')) {
    define('BASE_URL', rtrim((string) getenv('APP_BASE_URL'), '/'));
}

function url(string $path = ''): string {
    return BASE_URL . '/' . ltrim($path, '/');
}

// URL absolut untuk tautan yang dikirim lewat email. APP_URL diisi origin
// (mis. https://sipoli.example.com) tanpa path aplikasi; path subfolder tetap
// ditambahkan lewat APP_BASE_URL.
function app_url(string $path = ''): string {
    $base = rtrim((string) getenv('APP_URL'), '/');
    if ($base === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host  = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base  = ($https ? 'https' : 'http') . '://' . $host;
    }

    return $base . url($path);
}

function redirect(string $path): void {
    header('Location: ' . url($path));
    exit;
}

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function flash_pull(string $key): ?string {
    $value = $_SESSION[$key] ?? null;
    unset($_SESSION[$key]);
    return is_string($value) ? $value : null;
}

// Sesi dimulai oleh config/database.php setelah koneksi PDO tersedia.
// Dengan begitu handler database bisa dipakai tanpa koneksi ganda.
