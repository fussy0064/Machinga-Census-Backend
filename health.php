<?php
// Quick check that PHP and the database are working (no secrets returned)
require __DIR__ . '/config.php';
try {
    db()->query('SELECT 1 FROM traders LIMIT 1');
    json_out(200, ['success' => true, 'database' => 'ok']);
} catch (Throwable $e) {
    error_log('health.php: ' . $e->getMessage());
    json_out(503, ['success' => false, 'database' => 'down']);
}
