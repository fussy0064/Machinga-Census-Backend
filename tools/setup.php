<?php
// Run once on the server after updating (safe to run again):
//   php tools/setup.php
// 1) adds the login tables, 2) creates a supervisor, or sets a new password for an existing one,
// 3) gives traders without an officer to the first supervisor.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../auth.php';

// Ask one question in the terminal (hidden for passwords)
function ask(string $label, bool $hidden = false): string
{
    echo $label . ': ';
    if ($hidden) shell_exec('stty -echo 2>/dev/null');
    $line = fgets(STDIN);
    if ($hidden) { shell_exec('stty echo 2>/dev/null'); echo "\n"; }
    if ($line === false) exit("No input\n");
    return $hidden ? rtrim($line, "\r\n") : trim($line);
}

$pdo = db();
$pdo->exec("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(10) NOT NULL UNIQUE,
    zone VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('officer','supervisor') NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS api_tokens (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INT NOT NULL,
    last_used TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
    phone VARCHAR(10) PRIMARY KEY,
    fails INT NOT NULL,
    last_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
if (!$pdo->query("SHOW COLUMNS FROM traders LIKE 'officer_id'")->fetch()) {
    $pdo->exec('ALTER TABLE traders ADD COLUMN officer_id INT NULL, ADD INDEX idx_officer (officer_id)');
}
echo "Database is ready.\n\nSupervisor account\n";

$phone = ask('Phone (e.g. 0712345678)');
$find = $pdo->prepare('SELECT id, role FROM users WHERE phone = ?');
$find->execute([$phone]);
$user = $find->fetch();
if ($user && $user['role'] !== 'supervisor') exit("That phone number belongs to a field officer.\n");

if (!$user) {
    $name = ask('Full name');
    $zone = ask('Zone');
    if ($errors = account_errors($name, $phone, $zone)) exit(implode("\n", $errors) . "\n");
} else {
    echo "This supervisor exists: setting a new password.\n";
}
$password = ask('Password (8+ characters, hidden)', true);
if ($error = password_error($password)) exit("$error\n");
if ($password !== ask('Password again', true)) exit("The passwords are not the same.\n");
$hash = password_hash($password, PASSWORD_BCRYPT);

if ($user) {
    $pdo->prepare('UPDATE users SET password_hash = ?, active = 1 WHERE id = ?')->execute([$hash, $user['id']]);
    $pdo->prepare('DELETE FROM api_tokens WHERE user_id = ?')->execute([$user['id']]);
    $pdo->prepare('DELETE FROM login_attempts WHERE phone = ?')->execute([$phone]);
} else {
    $pdo->prepare("INSERT INTO users (full_name, phone, zone, password_hash, role) VALUES (?, ?, ?, ?, 'supervisor')")
        ->execute([$name, $phone, $zone, $hash]);
}
// server_received_at = itself keeps the original upload times
$given = $pdo->exec("UPDATE traders SET server_received_at = server_received_at,
    officer_id = (SELECT MIN(id) FROM users WHERE role = 'supervisor') WHERE officer_id IS NULL");
echo "Done. Supervisor saved. $given existing trader(s) assigned to the first supervisor.\n";
