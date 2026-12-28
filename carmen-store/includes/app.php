<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('carmen_sid');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+08:00'",
        ]);
    }
    return $pdo;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function peso($n): string { return '₱' . number_format((float)$n, 2); }
function redirect(string $to) { header('Location: ' . $to); exit; }
function code(string $prefix, $n): string { return $prefix . '-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT); }
function num_id($s): int { return (int)preg_replace('/\D/', '', (string)$s); }

function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function setting(string $k, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        try { $cache = db()->query('SELECT k, v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR); }
        catch (Throwable $t) { $cache = []; }
    }
    return isset($cache[$k]) && $cache[$k] !== '' ? $cache[$k] : $default;
}


function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'; }
function csrf_ok(): bool {
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && hash_equals(csrf(), $t);
}
function csrf_require() {
    if (!csrf_ok()) { http_response_code(419); exit('Your session expired. Go back, refresh the page and try again.'); }
}


function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $s = db()->prepare('SELECT id, full_name, username, email, role, status, created_at FROM users WHERE id = ?');
            $s->execute([$_SESSION['uid']]);
            $row = $s->fetch();
            if ($row && $row['status'] === 'active') $u = $row; else unset($_SESSION['uid']);
        }
    }
    return $u;
}
function require_login(string $prefix = ''): array {
    $u = user();
    if (!$u) redirect($prefix . 'login.php?next=' . ($prefix ? 'admin/' : 'store.php'));
    return $u;
}
function require_admin(): array {
    $u = require_login('../');
    if ($u['role'] !== 'Administrator') {
        http_response_code(403);
        exit('Administrators only. <a href="../store.php">Back to the store</a>');
    }
    return $u;
}
function js_user(array $u): array {
    return ['fullName' => $u['full_name'], 'username' => $u['username'], 'email' => $u['email'],
            'role' => $u['role'], 'createdAt' => date('c', strtotime($u['created_at']))];
}


function save_product_image(array $f, ?string $old = null): string {
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('That image is too large. The limit is 2 MB.');
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('The image upload failed. Try again.');
    if ($f['size'] > 2 * 1024 * 1024) throw new RuntimeException('That image is too large. The limit is 2 MB.');
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Use a JPG, PNG, WebP or GIF image.');
    $dir = __DIR__ . '/../uploads/products';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the image. Make sure the uploads/products folder is writable.');
    delete_product_image($old);
    return $name;
}
function delete_product_image(?string $name): void {
    if ($name && preg_match('/^[a-f0-9]+\.(jpg|png|gif|webp)$/', $name)) @unlink(__DIR__ . '/../uploads/products/' . $name);
}

function product_thumb(array $p, string $base = ''): string {
    if (!empty($p['image'])) return '<img class="thumb" src="' . e($base . 'uploads/products/' . $p['image']) . '" alt="" loading="lazy">';
    return '<span class="thumb emo" aria-hidden="true">' . e($p['emoji']) . '</span>';
}
