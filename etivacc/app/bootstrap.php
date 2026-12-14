<?php
// Application bootstrap: sessions, database connection, helpers and security defaults.
$config = require __DIR__ . '/../config/config.php';
date_default_timezone_set($config['timezone']);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('ETIVACCSESSID');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO {
    static $pdo = null;
    global $config;
    if ($pdo === null) {
        $d = $config['db'];
        $dsn = "mysql:host={$d['host']};dbname={$d['name']};charset={$d['charset']}";
        $pdo = new PDO($dsn, $d['user'], $d['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $path): never { global $config; header('Location: ' . $config['base_url'] . '/' . ltrim($path, '/')); exit; }
function csrf_token(): string { if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function verify_csrf(): void {
    $token = $_POST['_csrf'] ?? '';
    if (!$token || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        http_response_code(419); exit('Your session form token expired. Go back, refresh, and try again.');
    }
}
function flash(string $type, string $message): void { $_SESSION['_flash'] = compact('type','message'); }
function get_flash(): ?array { $f = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']); return $f; }
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    global $config;
    if (!current_user()) redirect('login.php');
    if (time() - ($_SESSION['last_activity'] ?? time()) > $config['session_timeout']) {
        session_unset(); session_destroy(); redirect('login.php?expired=1');
    }
    $_SESSION['last_activity'] = time();
}
function require_role(array $roles): void { require_login(); if (!in_array(current_user()['role'], $roles, true)) { http_response_code(403); exit('You are not authorized to access this page.'); } }
function audit(string $action, string $entity, ?int $entityId = null, string $details = ''): void {
    $u = current_user();
    $stmt = db()->prepare('INSERT INTO audit_logs(user_id, username, action, entity, entity_id, details, ip_address) VALUES(?,?,?,?,?,?,?)');
    $stmt->execute([$u['id'] ?? null, $u['username'] ?? 'SYSTEM', $action, $entity, $entityId, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
}
function stock_total(int $vaccineId): int {
    $s = db()->prepare("SELECT COALESCE(SUM(remaining_doses),0) FROM batches WHERE vaccine_id=? AND status='active'");
    $s->execute([$vaccineId]); return (int)$s->fetchColumn();
}
function vaccine_status(array $v): string {
    $today = date('Y-m-d');
    $s = db()->prepare("SELECT MIN(expiration_date) FROM batches WHERE vaccine_id=? AND status='active' AND remaining_doses>0");
    $s->execute([$v['id']]); $nearest = $s->fetchColumn();
    if ($nearest && $nearest < $today) return 'Expired';
    if ((int)$v['total_stock'] <= (int)$v['minimum_stock']) return 'Low Stock';
    if ($nearest && (int)((strtotime($nearest)-strtotime($today))/86400) <= (int)$v['alert_days']) return 'Near Expiry';
    return 'Normal';
}
function format_date(?string $date): string { return $date ? date('M d, Y', strtotime($date)) : '—'; }
