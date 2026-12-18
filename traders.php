<?php
// Read uploaded traders as JSON (needs API key). ?uuid=... for one record.
require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(405, ['success' => false, 'error' => 'Use GET']);
}
require_api_key();

$cols = 'uuid, full_name, phone, gender, business_type, market_area, daily_capital, registration_date,
         photo_file, latitude, longitude, created_at, updated_at, server_received_at';
try {
    if (isset($_GET['uuid'])) {
        $stmt = db()->prepare("SELECT $cols FROM traders WHERE uuid = ?");
        $stmt->execute([strtolower(trim((string)$_GET['uuid']))]);
        $row = $stmt->fetch();
        if (!$row) json_out(404, ['success' => false, 'error' => 'Not found']);
        json_out(200, ['success' => true, 'trader' => $row]);
    }
    $limit = min(max((int)($_GET['limit'] ?? 50), 1), 500);
    $stmt = db()->prepare("SELECT $cols FROM traders ORDER BY server_received_at DESC, id DESC LIMIT ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    json_out(200, ['success' => true, 'count' => count($rows), 'traders' => $rows]);
} catch (Throwable $e) {
    error_log('traders.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
