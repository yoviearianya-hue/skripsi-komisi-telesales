<?php
/**
 * Bootstrap Konfigurasi & Sesi Aman (cPanel Shared Hosting Compatible)
 * - Tidak bergantung pada putenv(), shell_exec(), atau Composer runtime.
 * - Memprioritaskan secrets.php di luar public_html (/home/laporant/alfa_wolf_private/config/secrets.php).
 */

if (!defined('APP_BOOT')) {
    http_response_code(403);
    exit('Forbidden');
}

date_default_timezone_set('Asia/Jakarta');

/** @return array<string,mixed> */
function load_env_file_array(string $envPath): array
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return [];
    }
    $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $out = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '' || str_starts_with($trim, '#')) {
            continue;
        }
        $pos = strpos($trim, '=');
        if ($pos === false) {
            continue;
        }
        $k = trim(substr($trim, 0, $pos));
        $v = trim(substr($trim, $pos + 1));
        if (strlen($v) >= 2 && (($v[0] === '"' && $v[strlen($v) - 1] === '"') || ($v[0] === "'" && $v[strlen($v) - 1] === "'"))) {
            $v = substr($v, 1, -1);
        }
        if ($k !== '') {
            $out[$k] = $v;
        }
    }
    return $out;
}

function is_local_host_request(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $hostOnly = explode(':', $host)[0];
    return in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true);
}

/** @return array<string,mixed> */
function load_app_secrets(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $webRoot = dirname(__DIR__); // public_html / cpanel_public_html
    $candidates = [];

    $envSecrets = getenv('ALFA_WOLF_SECRETS_PATH');
    if (is_string($envSecrets) && $envSecrets !== '') {
        $candidates[] = $envSecrets;
    }
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\');
        $candidates[] = dirname($docRoot) . '/alfa_wolf_private/config/secrets.php';
    }
    $candidates[] = dirname($webRoot) . '/alfa_wolf_private/config/secrets.php';
    $candidates[] = dirname($webRoot, 2) . '/alfa_wolf_private/config/secrets.php';

    if (is_local_host_request()) {
        $candidates[] = __DIR__ . '/secrets.local.php';
        $candidates[] = dirname($webRoot) . '/config/secrets.local.php';
    }

    $cfg = [];
    foreach ($candidates as $path) {
        if ($path !== '' && is_file($path) && is_readable($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                $cfg = $loaded;
                break;
            }
        }
    }

    // Fallback ke .env di area privat (jika secrets.php belum dipakai)
    if (empty($cfg)) {
        $envPaths = [
            dirname($webRoot) . '/alfa_wolf_private/.env',
            dirname($webRoot, 2) . '/alfa_wolf_private/.env',
        ];
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $envPaths[] = dirname(rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\')) . '/alfa_wolf_private/.env';
        }
        if (is_local_host_request()) {
            $envPaths[] = dirname($webRoot) . '/.env';
        }
        foreach ($envPaths as $ep) {
            $envData = load_env_file_array($ep);
            if (!empty($envData)) {
                $cfg = $envData;
                break;
            }
        }
    }

    $defaults = [
        'APP_ENV'            => 'production',
        'APP_URL'            => 'https://laporantelesalesoxygen.my.id',
        'APP_TIMEZONE'       => 'Asia/Jakarta',
        'DB_DRIVER'          => 'mysql',
        'DB_HOST'            => 'localhost',
        'DB_PORT'            => '3306',
        'DB_NAME'            => '',
        'DB_USER'            => '',
        'DB_PASS'            => '',
        'DB_CHARSET'         => 'utf8mb4',
        'DB_SQLITE_PATH'     => '',
        'TELEGRAM_BOT_TOKEN' => '',
        'TELEGRAM_CHAT_ID'   => '',
        'PRIVATE_UPLOAD_DIR' => dirname($webRoot) . '/alfa_wolf_private/uploads',
        'PRIVATE_LOG_DIR'    => dirname($webRoot) . '/alfa_wolf_private/logs',
    ];

    foreach ($defaults as $k => $v) {
        if (!isset($cfg[$k]) || $cfg[$k] === '') {
            $envVal = getenv($k);
            $cfg[$k] = ($envVal !== false && $envVal !== '') ? $envVal : $v;
        }
    }

    if (!empty($cfg['APP_TIMEZONE'])) {
        @date_default_timezone_set((string)$cfg['APP_TIMEZONE']);
    }

    $cached = $cfg;
    return $cached;
}

function app_cfg(string $key, $default = null)
{
    $cfg = load_app_secrets();
    return $cfg[$key] ?? $default;
}

function is_local_env(): bool
{
    return strtolower((string)app_cfg('APP_ENV', 'production')) === 'local' && is_local_host_request();
}

function bootstrap_session(): void
{
    if (PHP_SAPI === 'cli') {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    // Pastikan session.save_path kompatibel dengan shared hosting cPanel / CloudLinux
    $curSavePath = (string)ini_get('session.save_path');
    $cleanSavePath = $curSavePath;
    if (strpos($curSavePath, ';') !== false) {
        $parts = explode(';', $curSavePath);
        $cleanSavePath = end($parts) ?: '';
    }
    if ($cleanSavePath === '' || !@is_dir($cleanSavePath) || !@is_writable($cleanSavePath)) {
        $privSess = dirname(__DIR__) . '/uploads/.sessions';
        $tmpSess = rtrim(sys_get_temp_dir(), '/\\') . '/alfa_wolf_sessions';
        if (@is_dir($tmpSess) || @mkdir($tmpSess, 0700, true)) {
            @ini_set('session.save_path', $tmpSess);
        } elseif (@is_dir($privSess) || @mkdir($privSess, 0700, true)) {
            @ini_set('session.save_path', $privSess);
        }
    }

    @ini_set('session.gc_maxlifetime', '28800'); // 8 jam — cukup untuk 1 shift Telesales (08:30-17:30 WIB)
    @ini_set('session.use_strict_mode', '1');  // Cegah serangan session fixation
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.use_only_cookies', '1');
    if (!is_local_host_request()) {
        @ini_set('display_errors', '0');
        @ini_set('log_errors', '1');
    }
    if (PHP_VERSION_ID >= 70300) {
        @session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    @session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function get_csrf_token(): string
{
    bootstrap_session();
    return (string)($_SESSION['csrf_token'] ?? '');
}

function send_security_headers(bool $isApi = false): void
{
    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if ($isHttps && !is_local_host_request()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self' https://docs.google.com https://cdn.jsdelivr.net; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none';");
    // Anti-cache untuk API maupun entry HTML agar token CSRF & sesi tidak pernah basi (bfcache / proxy / LiteSpeed)
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    if ($isApi) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

function json_response(bool $ok, $data = null, string $message = '', array $errors = [], int $httpCode = 200): void
{
    send_security_headers(true);
    http_response_code($httpCode);
    echo json_encode([
        'ok'      => $ok,
        'data'    => $data,
        'message' => $message,
        'errors'  => $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** @return array<string,mixed> */
function read_json_input(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $dec = json_decode($raw, true);
        if (is_array($dec)) {
            return $dec;
        }
    }
    return $_POST;
}

function require_csrf_api(?array $body = null): void
{
    // Defense-in-depth: cek Origin header bila dikirim browser (cegah cross-site mutation)
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($origin !== '' && $host !== '' && PHP_SAPI !== 'cli') {
        $origHost = strtolower((string)(parse_url($origin, PHP_URL_HOST) ?? ''));
        $origPort = parse_url($origin, PHP_URL_PORT);
        $curHostOnly = explode(':', $host)[0];
        $curPort = str_contains($host, ':') ? (int)explode(':', $host)[1] : null;
        if ($origHost !== '' && ($origHost !== $curHostOnly || ($origPort !== null && $curPort !== null && $origPort !== $curPort))) {
            json_response(false, null, 'Origin request tidak diizinkan (proteksi CSRF lintas domain).', ['csrf' => 'bad_origin'], 403);
        }
    }

    $expected = get_csrf_token();
    $hdr = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($hdr === '' && function_exists('getallheaders')) {
        $all = getallheaders();
        if (is_array($all)) {
            foreach ($all as $k => $v) {
                if (strtolower((string)$k) === 'x-csrf-token' && is_string($v)) {
                    $hdr = $v;
                    break;
                }
            }
        }
    }
    $postTok = (string)(($body['csrf_token'] ?? $_POST['csrf_token'] ?? ''));
    $tok = $hdr !== '' ? $hdr : $postTok;
    if ($expected === '' || $tok === '' || !hash_equals($expected, $tok)) {
        json_response(false, null, 'CSRF token tidak valid atau kedaluwarsa. Muat ulang halaman.', ['csrf' => 'invalid'], 403);
    }
}

function now_wib(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
}

function today_wib(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
}

function current_month_wib(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m');
}
