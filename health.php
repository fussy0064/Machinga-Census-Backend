<?php
// Quick check that PHP and the database are working (no secrets returned)
require __DIR__ . '/config.php';
try {
    db()->query('SELECT 1 FROM traders LIMIT 1');
    try {
        db()->query('SELECT 1 FROM users LIMIT 1');
    } catch (Throwable $e) {
        json_out(503, ['success' => false, 'database' => 'needs setup: run tools/setup.php']);
    }
    json_out(200, ['success' => true, 'database' => 'ok']);
} catch (Throwable $e) {
    error_log('health.php: ' . $e->getMessage());
    json_out(503, ['success' => false, 'database' => 'down']);
}
