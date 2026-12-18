<?php
// Settings come from environment variables (Docker / AWS).
// The fallback values are for local XAMPP testing only.
function env_or(string $name, string $default): string
{
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

define('DB_HOST', env_or('DB_HOST', '127.0.0.1'));
define('DB_PORT', env_or('DB_PORT', '3306'));
define('DB_NAME', env_or('DB_NAME', 'machinga_db'));
define('DB_USER', env_or('DB_USER', 'root'));
define('DB_PASS', env_or('DB_PASS', ''));
define('API_KEY', env_or('API_KEY', 'change-me-123'));
define('ADMIN_USER', env_or('ADMIN_USER', 'admin'));
define('ADMIN_PASS', env_or('ADMIN_PASS', '')); // empty = list.php only opens on localhost
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('MAX_PHOTO_BYTES', 2 * 1024 * 1024); // 2 MB

// Open one PDO connection to MySQL
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

// Send a JSON answer and stop
function json_out(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// Stop with 401 unless the X-API-KEY header is correct
function require_api_key(): void
{
    $key = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if (!hash_equals(API_KEY, $key)) {
        json_out(401, ['success' => false, 'error' => 'Invalid or missing API key']);
    }
}

// Protect web pages: username/password login, or localhost only if no password is set
function require_admin(): void
{
    if (ADMIN_PASS === '') {
        $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if ($local) return;
        http_response_code(403);
        exit('Set ADMIN_PASS on the server to open this page remotely.');
    }
    $user = $_SERVER['PHP_AUTH_USER'] ?? '';
    $pass = $_SERVER['PHP_AUTH_PW'] ?? '';
    if (!hash_equals(ADMIN_USER, $user) || !hash_equals(ADMIN_PASS, $pass)) {
        header('WWW-Authenticate: Basic realm="Machinga Census"');
        http_response_code(401);
        exit('Login required');
    }
}
