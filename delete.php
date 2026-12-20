<?php
// Delete one trader and its photo. Officers: only their own. Supervisors: any.
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, ['success' => false, 'error' => 'Use POST']);
$user = require_login();

$uuid = strtolower(trim((string)($_POST['uuid'] ?? '')));
if ($uuid === '') json_out(400, ['success' => false, 'error' => 'uuid is required']);

try {
    $pdo = db();
    $pdo->beginTransaction();
    $find = $pdo->prepare('SELECT photo_file, officer_id FROM traders WHERE uuid = ? FOR UPDATE');
    $find->execute([$uuid]);
    $trader = $find->fetch();

    if ($trader && $user['role'] === 'officer' && (int)$trader['officer_id'] !== $user['id']) {
        $pdo->rollBack();
        json_out(403, ['success' => false, 'error' => 'This trader belongs to another officer']);
    }
    $pdo->prepare('DELETE FROM traders WHERE uuid = ?')->execute([$uuid]);
    $pdo->commit();

    if ($trader && $trader['photo_file']) {
        @unlink(UPLOAD_DIR . '/' . basename($trader['photo_file']));
    }
    // Already gone (or never uploaded) is fine too: the phone may ask twice
    json_out(200, ['success' => true, 'uuid' => $uuid]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('delete.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
