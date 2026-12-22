<?php
// Read uploaded traders as JSON (needs login). ?uuid=... for one record.
// Officers get only their own traders.
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(405, ['success' => false, 'error' => 'Use GET']);
}
$user = require_login();

$cols = 'uuid, full_name, phone, gender, business_type, market_area, daily_capital, registration_date,
         photo_file, latitude, longitude, created_at, updated_at, server_received_at, officer_id';
try {
    if (isset($_GET['uuid'])) {
        $stmt = db()->prepare("SELECT $cols FROM traders WHERE uuid = ? AND officer_id = ?");
        $stmt->execute([strtolower(trim((string)$_GET['uuid'])), $user['id']]);
        $row = $stmt->fetch();
        if (!$row) json_out(404, ['success' => false, 'error' => 'Not found']);
        if (isset($_GET['photo_version'])) {
            $path = UPLOAD_DIR . '/' . basename($row['photo_file']);
            if ((string)$row['updated_at'] !== $_GET['photo_version'] || !is_file($path)) {
                json_out(409, ['success' => false, 'error' => 'Photo unavailable or changed']);
            }
            header('Content-Type: image/jpeg');
            header('Cache-Control: private, no-store');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        json_out(200, ['success' => true, 'trader' => $row]);
    }
    // Export: all traders in pages, oldest first. Send the last id you got to get the next page.
    if (isset($_GET['after_id'])) {
        $stmt = db()->prepare(
            "SELECT id, $cols FROM traders WHERE id > ? AND officer_id = ? ORDER BY id LIMIT 500"
        );
        $stmt->execute([(int)$_GET['after_id'], $user['id']]);
        $rows = $stmt->fetchAll();
        json_out(200, ['success' => true, 'count' => count($rows), 'traders' => $rows]);
    }
    $limit = min(max((int)($_GET['limit'] ?? 50), 1), 500);
    $stmt = db()->prepare("SELECT $cols FROM traders WHERE officer_id = ?
                          ORDER BY server_received_at DESC, id DESC LIMIT ?");
    $stmt->bindValue(1, $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    json_out(200, ['success' => true, 'count' => count($rows), 'traders' => $rows]);
} catch (Throwable $e) {
    error_log('traders.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
