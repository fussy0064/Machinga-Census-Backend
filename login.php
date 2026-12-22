<?php
// Log in with phone number + password. Returns a login key for the X-AUTH-TOKEN header.
require __DIR__ . '/auth.php';

const MAX_TRIES = 5; // wrong passwords allowed in 15 minutes

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, ['success' => false, 'error' => 'Use POST']);

$phone = trim((string)($_POST['phone'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$wrong = ['success' => false, 'error' => 'Wrong phone number or password'];
if (!preg_match('/^0[67]\d{8}$/D', $phone) || $password === '') json_out(401, $wrong);

try {
    $pdo = db();

    // Too many wrong passwords: wait, so nobody can guess a password
    $tries = $pdo->prepare('SELECT fails FROM login_attempts WHERE phone = ? AND last_at > NOW() - INTERVAL 15 MINUTE');
    $tries->execute([$phone]);
    if ((int)$tries->fetchColumn() >= MAX_TRIES) {
        json_out(429, ['success' => false, 'error' => 'Too many tries. Wait 15 minutes and try again.']);
    }

    $find = $pdo->prepare('SELECT * FROM users WHERE phone = ? AND active = 1 AND role = ?');
    $find->execute([$phone, 'officer']);
    $user = $find->fetch();

    // Unknown phone: still check a dummy password, so the answer takes equally long
    $hash = $user ? $user['password_hash'] : password_hash('dummy', PASSWORD_BCRYPT);
    if (!password_verify($password, $hash) || !$user) {
        $pdo->prepare(
            'INSERT INTO login_attempts (phone, fails, last_at) VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE fails = IF(last_at > NOW() - INTERVAL 15 MINUTE, fails + 1, 1), last_at = NOW()'
        )->execute([$phone]);
        json_out(401, $wrong);
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE phone = ?')->execute([$phone]);
    $pdo->exec('DELETE FROM api_tokens WHERE last_used < NOW() - INTERVAL ' . TOKEN_DAYS . ' DAY');

    // The database only stores a hash, so a leaked database does not leak working keys
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO api_tokens (token_hash, user_id) VALUES (?, ?)')
        ->execute([hash('sha256', $token), $user['id']]);

    json_out(200, ['success' => true, 'token' => $token, 'user' => [
        'id' => (int)$user['id'], 'full_name' => $user['full_name'], 'phone' => $user['phone'],
        'zone' => $user['zone'], 'role' => $user['role'],
    ]]);
} catch (Throwable $e) {
    error_log('login.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
