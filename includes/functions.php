<?php
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function redirect($path) {
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

function dashboard_path($role) {
    if ($role === 'admin')  return 'admin/dashboard.php';
    if ($role === 'owner')  return 'owner/dashboard.php';
    return 'index.php';   
}


function set_flash($type, $msg) { $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg]; }

function show_flash() {
    if (empty($_SESSION['flash'])) return;
    foreach ($_SESSION['flash'] as $f) {
        echo '<div class="alert alert-' . e($f['type']) . ' alert-dismissible fade show" role="alert">'
           . e($f['msg'])
           . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
}

// CSRF protection
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function db_count($pdo, $sql, $params = []) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
}

// Saves a notification
function add_notification($pdo, $user_id, $message, $link = null) {
    $st = $pdo->prepare('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)');
    $st->execute([$user_id, mb_substr($message, 0, 250), $link]);
}


function notify_admins($pdo, $message, $link = null) {
    $ids = $pdo->query("SELECT user_id FROM users WHERE role='admin' AND account_status='active'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) { add_notification($pdo, (int)$id, $message, $link); }
}

define('MAX_IMAGE_BYTES', 2 * 1024 * 1024);
define('MAX_IMAGES', 10);

// Checks uploaded photos
function validate_images($field, $room_left) {
    $errors = []; $valid = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return [$errors, $valid];
    $f = $_FILES[$field];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    for ($i = 0; $i < count($f['name']); $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $label = $f['name'][$i];
        if ($f['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = "$label could not be uploaded (it may be too large)."; continue; }
        if ($f['size'][$i] > MAX_IMAGE_BYTES) { $errors[] = "$label is larger than 2 MB."; continue; }
        $mime = $finfo->file($f['tmp_name'][$i]);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
        if (!$ext || !@getimagesize($f['tmp_name'][$i])) { $errors[] = "$label must be a JPG or PNG image."; continue; }
        $valid[] = ['tmp' => $f['tmp_name'][$i], 'ext' => $ext];
    }
    if (count($valid) > max(0, $room_left)) $errors[] = 'A property can have at most ' . MAX_IMAGES . ' photos.';
    return [$errors, $valid];
}

function store_images($valid, $property_id) {
    $dir = __DIR__ . '/../uploads/properties/';
    $paths = [];
    foreach ($valid as $v) {
        $name = 'p' . $property_id . '_' . bin2hex(random_bytes(8)) . '.' . $v['ext'];
        if (move_uploaded_file($v['tmp'], $dir . $name)) $paths[] = 'uploads/properties/' . $name;
    }
    return $paths;
}

function delete_image_file($path) {
    $full = realpath(__DIR__ . '/../' . $path);
    $base = realpath(__DIR__ . '/../uploads/properties');
    if ($full && $base && strpos($full, $base) === 0 && is_file($full)) unlink($full);
}

// Only allows safe internal page names like "property.php?id=3" (blocks links to other sites)
function safe_next($p) {
    $p = (string)$p;
    if ($p === '' || strlen($p) > 300) return '';
    if (!preg_match('#^[a-zA-Z0-9_\-]+(/[a-zA-Z0-9_\-]+)\.php(\?[a-zA-Z0-9_=&%.\-])?$#', $p)) return '';
    return $p;
}