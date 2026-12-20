<?php
// Supervisors only. GET = list field officers. POST action = create | set_active | set_password.
require __DIR__ . '/auth.php';
require_login('supervisor');

$in = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
$invalid = fn(array $errors) => json_out(400, ['success' => false, 'error' => reset($errors), 'errors' => $errors]);

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $rows = $pdo->query(
            "SELECT u.id, u.full_name, u.phone, u.zone, u.active,
                    (SELECT COUNT(*) FROM traders t WHERE t.officer_id = u.id) AS traders
             FROM users u WHERE u.role = 'officer' ORDER BY u.full_name"
        )->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['traders'] = (int)$row['traders'];
            $row['active'] = (bool)$row['active'];
        }
        json_out(200, ['success' => true, 'officers' => $rows]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, ['success' => false, 'error' => 'Use GET or POST']);

    $password = (string)($_POST['password'] ?? '');

    if ($in('action') === 'create') {
        $errors = account_errors($in('full_name'), $in('phone'), $in('zone'));
        if ($error = password_error($password)) $errors['password'] = $error;
        if ($errors) $invalid($errors);
        try {
            $pdo->prepare("INSERT INTO users (full_name, phone, zone, password_hash, role) VALUES (?, ?, ?, ?, 'officer')")
                ->execute([$in('full_name'), $in('phone'), $in('zone'), password_hash($password, PASSWORD_BCRYPT)]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e; // 23000 = phone already used
            $invalid(['phone' => 'This phone number already has an account']);
        }
        json_out(200, ['success' => true, 'id' => (int)$pdo->lastInsertId()]);
    }

    // The other actions change one existing officer (never a supervisor)
    $id = (int)$in('id');
    $find = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'officer'");
    $find->execute([$id]);
    if (!$find->fetch()) json_out(404, ['success' => false, 'error' => 'Officer not found']);

    if ($in('action') === 'set_active' && in_array($in('active'), ['0', '1'], true)) {
        $pdo->prepare('UPDATE users SET active = ? WHERE id = ?')->execute([(int)$in('active'), $id]);
    } elseif ($in('action') === 'set_password') {
        if ($error = password_error($password)) $invalid(['password' => $error]);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_BCRYPT), $id]);
    } else {
        json_out(400, ['success' => false, 'error' => 'Unknown action']);
    }
    // Log the officer out everywhere after either change
    $pdo->prepare('DELETE FROM api_tokens WHERE user_id = ?')->execute([$id]);
    json_out(200, ['success' => true, 'id' => $id]);
} catch (Throwable $e) {
    error_log('officers.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
