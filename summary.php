<?php
// Supervisors only: totals over all officers' traders.
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_out(405, ['success' => false, 'error' => 'Use GET']);
require_login('supervisor');

const DAY_MS = 86400000;
const TANZANIA_MS = 3 * 3600 * 1000; // Tanzania is UTC+3 all year, so days start at local midnight

try {
    $pdo = db();
    // Run a "name, total" query and return its rows
    $totals = fn(string $sql): array => array_map(
        fn($r) => ['name' => (string)$r['name'], 'total' => (int)$r['total']], $pdo->query($sql)->fetchAll()
    );

    // Last 7 days, newest first; days without traders show 0
    $dayOf = 'FLOOR((registration_date + ' . TANZANIA_MS . ') / ' . DAY_MS . ')';
    $today = intdiv((int)(microtime(true) * 1000) + TANZANIA_MS, DAY_MS);
    $counts = [];
    foreach ($totals("SELECT $dayOf AS name, COUNT(*) AS total FROM traders
                      WHERE $dayOf BETWEEN $today - 6 AND $today GROUP BY $dayOf") as $row) {
        $counts[(int)$row['name']] = $row['total'];
    }
    $perDay = [];
    for ($d = $today; $d > $today - 7; $d--) {
        $perDay[] = ['name' => gmdate('Y-m-d', $d * 86400), 'total' => $counts[$d] ?? 0];
    }

    json_out(200, [
        'success' => true,
        'total' => (int)$pdo->query('SELECT COUNT(*) FROM traders')->fetchColumn(),
        'today' => $perDay[0]['total'],
        'officers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'officer' AND active = 1")->fetchColumn(),
        'per_day' => $perDay,
        'per_area' => $totals('SELECT market_area AS name, COUNT(*) AS total FROM traders GROUP BY market_area ORDER BY total DESC, name'),
        'per_type' => $totals('SELECT business_type AS name, COUNT(*) AS total FROM traders GROUP BY business_type ORDER BY total DESC, name'),
        'per_officer' => $totals('SELECT u.full_name AS name, COUNT(*) AS total FROM traders t
                                  JOIN users u ON u.id = t.officer_id GROUP BY u.id, u.full_name ORDER BY total DESC, name'),
    ]);
} catch (Throwable $e) {
    error_log('summary.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
