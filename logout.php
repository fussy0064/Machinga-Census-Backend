<?php
// Make this phone's login key stop working
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, ['success' => false, 'error' => 'Use POST']);
require_login();
try {
    db()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')
        ->execute([hash('sha256', (string)$_SERVER['HTTP_X_AUTH_TOKEN'])]);
    json_out(200, ['success' => true]);
} catch (Throwable $e) {
    error_log('logout.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
