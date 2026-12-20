<?php
// Read uploaded traders as JSON (needs login). ?uuid=... for one record.
// Officers get only their own traders; supervisors get everyone's.
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(405, ['success' => false, 'error' => 'Use GET']);
}
$user = require_login();
$seesAll = $user['role'] === 'supervisor' ? 1 : 0;

$cols = 'uuid, full_name, phone, gender, business_type, market_area, daily_capital, registration_date,
         photo_file, latitude, longitude, created_at, updated_at, server_received_at, officer_id';
try {
    if (isset($_GET['uuid'])) {
        $stmt = db()->prepare("SELECT $cols FROM traders WHERE uuid = ? AND (? = 1 OR officer_id = ?)");
        $stmt->execute([strtolower(trim((string)$_GET['uuid'])), $seesAll, $user['id']]);
        $row = $stmt->fetch();
        if (!$row) json_out(404, ['success' => false, 'error' => 'Not found']);
        json_out(200, ['success' => true, 'trader' => $row]);
    }
    // Export: all traders in pages, oldest first. Send the last id you got to get the next page.
    if (isset($_GET['after_id'])) {
        $stmt = db()->prepare(
            'SELECT t.*, u.full_name AS officer_name FROM traders t LEFT JOIN users u ON u.id = t.officer_id
             WHERE t.id > ? AND (? = 1 OR t.officer_id = ?) ORDER BY t.id LIMIT 500'
        );
        $stmt->execute([(int)$_GET['after_id'], $seesAll, $user['id']]);
        $rows = $stmt->fetchAll();
        json_out(200, ['success' => true, 'count' => count($rows), 'traders' => $rows]);
    }
    $limit = min(max((int)($_GET['limit'] ?? 50), 1), 500);
    $stmt = db()->prepare("SELECT $cols FROM traders WHERE ? = 1 OR officer_id = ?
                          ORDER BY server_received_at DESC, id DESC LIMIT ?");
    $stmt->bindValue(1, $seesAll, PDO::PARAM_INT);
    $stmt->bindValue(2, $user['id'], PDO::PARAM_INT);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    json_out(200, ['success' => true, 'count' => count($rows), 'traders' => $rows]);
} catch (Throwable $e) {
    error_log('traders.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
