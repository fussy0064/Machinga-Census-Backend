<?php
// Receives one trader from the phone (multipart form + photo) and saves it in MySQL.
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(405, ['success' => false, 'error' => 'Use POST']);
}
$user = require_login();

// If the body was bigger than post_max_size, PHP gives us empty $_POST
if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_out(413, ['success' => false, 'error' => 'Request too large']);
}

const GENDERS = ['Male', 'Female'];
const BUSINESS_TYPES = ['Food', 'Clothes', 'Electronics', 'Shoes', 'Other'];
const MARKET_AREAS = ['Kariakoo', 'Mbagala', 'Ubungo', 'Tegeta', 'Other'];

$in = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
$errors = [];

// ---- Validate every field again (never trust the phone) ----
$uuid = strtolower($in('uuid'));
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) {
    $errors['uuid'] = 'Invalid uuid';
}

$fullName = $in('full_name');
if (preg_match_all('/\p{L}/u', $fullName) < 3 || preg_match_all('/./su', $fullName) > 100) {
    $errors['full_name'] = 'Name must have at least 3 letters (max 100 characters)';
}

$phone = $in('phone');
if (!preg_match('/^0[67]\d{8}$/', $phone)) {
    $errors['phone'] = 'Phone must be 10 digits starting with 06 or 07';
}

$gender = $in('gender');
if (!in_array($gender, GENDERS, true)) $errors['gender'] = 'Gender must be Male or Female';

$businessType = $in('business_type');
if (!in_array($businessType, BUSINESS_TYPES, true)) $errors['business_type'] = 'Unknown business type';

$marketArea = $in('market_area');
if (!in_array($marketArea, MARKET_AREAS, true)) $errors['market_area'] = 'Unknown market area';

$capital = $in('daily_capital');
if (!is_numeric($capital) || (float)$capital <= 0 || (float)$capital > 999999999999) {
    $errors['daily_capital'] = 'Daily capital must be a number greater than 0';
}

$nowMs = (int)(microtime(true) * 1000);
$oneDayMs = 24 * 60 * 60 * 1000; // allow for phone time zones / clock drift
$millisField = function (string $k) use ($in, $nowMs, $oneDayMs, &$errors): int {
    $v = $in($k);
    if (!ctype_digit($v) || (int)$v > $nowMs + $oneDayMs) {
        $errors[$k] = 'Must be a time in milliseconds, not in the future';
        return 0;
    }
    return (int)$v;
};
$registrationDate = $millisField('registration_date');
$createdAt = $millisField('created_at');
$updatedAt = $millisField('updated_at');

$lat = $in('latitude');
if (!is_numeric($lat) || (float)$lat < -90 || (float)$lat > 90) $errors['latitude'] = 'Latitude must be -90 to 90';
$lng = $in('longitude');
if (!is_numeric($lng) || (float)$lng < -180 || (float)$lng > 180) $errors['longitude'] = 'Longitude must be -180 to 180';

// ---- Photo: required, JPEG only, max 2 MB ----
$photo = $_FILES['photo'] ?? null;
if (!$photo || $photo['error'] === UPLOAD_ERR_NO_FILE) {
    $errors['photo'] = 'Photo is required';
} elseif ($photo['error'] === UPLOAD_ERR_INI_SIZE || $photo['error'] === UPLOAD_ERR_FORM_SIZE || $photo['size'] > MAX_PHOTO_BYTES) {
    $errors['photo'] = 'Photo must be 2 MB or smaller';
} elseif ($photo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($photo['tmp_name'])) {
    $errors['photo'] = 'Photo upload failed';
} else {
    $ext = strtolower(pathinfo($photo['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']);
    if (!in_array($ext, ['jpg', 'jpeg'], true) || $mime !== 'image/jpeg') {
        $errors['photo'] = 'Photo must be a JPG/JPEG image';
    }
}

if ($errors) {
    json_out(400, ['success' => false, 'error' => 'Validation failed', 'errors' => $errors]);
}

// ---- Save the photo with a random name (never the user's file name) ----
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
$photoFile = bin2hex(random_bytes(16)) . '.jpg';
if (!move_uploaded_file($photo['tmp_name'], UPLOAD_DIR . '/' . $photoFile)) {
    json_out(500, ['success' => false, 'error' => 'Could not store photo']);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    // Look at the existing row (if any). FOR UPDATE locks it so two uploads can't mix.
    $find = $pdo->prepare('SELECT photo_file, updated_at, officer_id FROM traders WHERE uuid = ? FOR UPDATE');
    $find->execute([$uuid]);
    $existing = $find->fetch();

    // Officers may only change traders they registered themselves
    if ($existing && $user['role'] === 'officer' && (int)$existing['officer_id'] !== $user['id']) {
        $pdo->rollBack();
        @unlink(UPLOAD_DIR . '/' . $photoFile);
        json_out(403, ['success' => false, 'error' => 'This trader belongs to another officer']);
    }

    // LAST WRITE WINS: the same trader can be edited on two phones.
    // Every edit stamps updated_at with the time it was made. We only keep the
    // incoming copy if it is NEWER than what we already have; an older (or the same)
    // copy is ignored, so a late upload can never overwrite a more recent edit.
    if ($existing && $updatedAt <= (int)$existing['updated_at']) {
        $pdo->commit();
        @unlink(UPLOAD_DIR . '/' . $photoFile); // we don't need this older photo
        json_out(200, ['success' => true, 'uuid' => $uuid, 'ignored' => true,
                       'reason' => 'Server already has the same or a newer version']);
    }

    // Same uuid sent again = update that row, never a second row
    $sql = 'INSERT INTO traders
              (uuid, full_name, phone, gender, business_type, market_area, daily_capital,
               registration_date, photo_file, latitude, longitude, created_at, updated_at, officer_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              full_name = VALUES(full_name), phone = VALUES(phone), gender = VALUES(gender),
              business_type = VALUES(business_type), market_area = VALUES(market_area),
              daily_capital = VALUES(daily_capital), registration_date = VALUES(registration_date),
              photo_file = VALUES(photo_file), latitude = VALUES(latitude), longitude = VALUES(longitude),
              updated_at = VALUES(updated_at)';
    $pdo->prepare($sql)->execute([
        $uuid, $fullName, $phone, $gender, $businessType, $marketArea, $capital,
        $registrationDate, $photoFile, $lat, $lng, $createdAt, $updatedAt, $user['id'],
    ]);
    $pdo->commit();

    if ($existing && $existing['photo_file']) {
        @unlink(UPLOAD_DIR . '/' . basename($existing['photo_file']));
    }
    json_out(200, ['success' => true, 'uuid' => $uuid]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    @unlink(UPLOAD_DIR . '/' . $photoFile);
    error_log('upload.php: ' . $e->getMessage());
    json_out(500, ['success' => false, 'error' => 'Server error']);
}
