<?php
// Accounts and login keys. Every phone gets its own key (token) when its user logs in.
require_once __DIR__ . '/config.php';

const TOKEN_DAYS = 90; // a key stops working after this many days without use

// Stop with 401 unless a valid login key is sent; 403 if the user has the wrong role
function require_login(string $role = 'officer'): array
{
    $token = (string)($_SERVER['HTTP_X_AUTH_TOKEN'] ?? '');
    try {
        $stmt = db()->prepare(
            'SELECT u.id, u.full_name, u.phone, u.zone, u.role FROM api_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND u.active = 1 AND t.last_used > NOW() - INTERVAL ' . TOKEN_DAYS . ' DAY'
        );
        $stmt->execute([hash('sha256', $token)]);
        $user = $stmt->fetch();
        if ($user) {
            db()->prepare('UPDATE api_tokens SET last_used = NOW() WHERE token_hash = ?')
                ->execute([hash('sha256', $token)]);
        }
    } catch (Throwable $e) {
        error_log('auth.php: ' . $e->getMessage());
        json_out(500, ['success' => false, 'error' => 'Server error']);
    }
    if (!$user) json_out(401, ['success' => false, 'error' => 'Please log in']);
    if ($role !== null && $user['role'] !== $role) {
        json_out(403, ['success' => false, 'error' => 'You are not allowed to do this']);
    }
    $user['id'] = (int)$user['id'];
    return $user;
}

// Check the details of an account; returns a list of field => error
function account_errors(string $name, string $phone, string $zone): array
{
    $errors = [];
    if (preg_match_all('/\p{L}/u', $name) < 3 || preg_match_all('/./su', $name) > 100) {
        $errors['full_name'] = 'Name must have at least 3 letters (max 100 characters)';
    }
    if (!preg_match('/^0[67]\d{8}$/D', $phone)) $errors['phone'] = 'Phone must be 10 digits starting with 06 or 07';
    $zoneLength = preg_match_all('/./su', $zone);
    if (!$zoneLength || $zoneLength > 50) $errors['zone'] = 'Zone is required (max 50 characters)';
    return $errors;
}

// Passwords need 8 to 72 characters (72 is the most bcrypt can use)
function password_error(string $password): ?string
{
    $length = strlen($password);
    return ($length < 8 || $length > 72) ? 'Password must have 8 to 72 characters' : null;
}
