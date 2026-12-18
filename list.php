<?php
// Web page: table of all uploaded traders, newest first, with search by name or area.
require __DIR__ . '/config.php';
require_admin();

// Escape text before printing it in HTML (stops script injection)
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$q = trim((string)($_GET['q'] ?? ''));
$error = null;
$rows = [];
try {
    if ($q !== '') {
        $stmt = db()->prepare(
            'SELECT * FROM traders WHERE full_name LIKE ? OR market_area LIKE ?
             ORDER BY server_received_at DESC, id DESC LIMIT 500'
        );
        $like = '%' . $q . '%';
        $stmt->execute([$like, $like]);
    } else {
        $stmt = db()->query('SELECT * FROM traders ORDER BY server_received_at DESC, id DESC LIMIT 500');
    }
    $rows = $stmt->fetchAll();
} catch (Throwable $ex) {
    error_log('list.php: ' . $ex->getMessage());
    $error = 'Could not load traders. Is the database running?';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Machinga Census – Traders</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; background: #f5f6f8; color: #222; }
        header { background: #1b5e20; color: #fff; padding: 16px 24px; }
        header h1 { margin: 0; font-size: 20px; }
        main { padding: 16px 24px; }
        form { display: flex; gap: 8px; margin-bottom: 16px; }
        input[type=search] { flex: 1; max-width: 360px; padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px; }
        button, .clear { padding: 8px 14px; border: 0; border-radius: 6px; background: #1b5e20; color: #fff; text-decoration: none; font-size: 14px; }
        .clear { background: #777; }
        .count { color: #555; margin-bottom: 8px; }
        .wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #eee; vertical-align: middle; }
        th { background: #fafafa; font-size: 13px; color: #555; }
        tr:hover td { background: #f9fbf9; }
        td.num { text-align: right; font-variant-numeric: tabular-nums; }
        img.thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 6px; display: block; }
        .error { background: #fdecea; color: #b71c1c; padding: 10px; border-radius: 6px; }
    </style>
</head>
<body>
<header><h1>Machinga Census – Uploaded traders</h1></header>
<main>
    <form method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name or market area">
        <button type="submit">Search</button>
        <?php if ($q !== ''): ?><a class="clear" href="list.php">Clear</a><?php endif; ?>
    </form>

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php else: ?>
        <p class="count"><?= e(count($rows)) ?> trader(s)</p>
        <div class="wrap">
        <table>
            <thead>
            <tr>
                <th>Photo</th><th>Name</th><th>Phone</th><th>Gender</th><th>Business</th>
                <th>Area</th><th>Capital (TZS)</th><th>Registered</th><th>Location</th><th>Received</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <?php if ($r['photo_file']): ?>
                            <?php $src = 'uploads/' . rawurlencode(basename($r['photo_file'])); ?>
                            <a href="<?= e($src) ?>" target="_blank"><img class="thumb" src="<?= e($src) ?>" alt="photo"></a>
                        <?php endif; ?>
                    </td>
                    <td><?= e($r['full_name']) ?></td>
                    <td><?= e($r['phone']) ?></td>
                    <td><?= e($r['gender']) ?></td>
                    <td><?= e($r['business_type']) ?></td>
                    <td><?= e($r['market_area']) ?></td>
                    <td class="num"><?= e(number_format((float)$r['daily_capital'])) ?></td>
                    <td><?= e(date('Y-m-d', intdiv((int)$r['registration_date'], 1000))) ?></td>
                    <td><?= e($r['latitude'] . ', ' . $r['longitude']) ?></td>
                    <td><?= e($r['server_received_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
