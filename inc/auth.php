<?php
// ============================================================
//  Session, Authentication & Role-Based Access Control
// ============================================================
if (!ob_get_level()) ob_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('RG3POS');
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    @session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax',
    ]);
    session_start();
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

const ROLES = [
    'admin'     => 'Admin / Owner',
    'manager'   => 'Store Manager',
    'cashier'   => 'Cashier',
    'inventory' => 'Inventory Clerk',
];

// Permission => allowed roles
const PERMS = [
    'dashboard'  => ['admin', 'manager', 'cashier', 'inventory'],
    'pos'        => ['admin', 'manager', 'cashier'],
    'sales'      => ['admin', 'manager', 'cashier'],
    'customers'  => ['admin', 'manager', 'cashier'],
    'products'   => ['admin', 'manager', 'inventory'],
    'inventory'  => ['admin', 'manager', 'inventory'],
    'reports'    => ['admin', 'manager'],
    'cost'       => ['admin', 'manager'],   // makakita ng puhunan at profit
    'all_sales'  => ['admin', 'manager'],   // makita ang sales ng ibang cashier
    'logs'       => ['admin', 'manager'],
    'users'      => ['admin'],
    'settings'   => ['admin'],
];

function is_api(): bool
{
    return defined('IS_API');
}
function json_out(array $d, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d);
    exit;
}
function fail(string $msg, int $code = 400): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}
function input(): array
{
    static $in = null;
    if ($in === null) {
        $in = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($in)) $in = $_POST;
    }
    return $in;
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}

// ---- CSRF protection for every POST ----
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tok = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals($_SESSION['csrf'], (string)$tok)) {
        if (is_api()) fail('Invalid session token. Paki-refresh ang page.', 419);
        http_response_code(419);
        exit('Invalid session token. Bumalik at i-refresh ang page.');
    }
}

// ---- Refresh logged-in user from DB (para agad mag-apply ang role/disable changes) ----
if (!empty($_SESSION['user']['id'])) {
    $fresh = one("SELECT id, username, full_name, role, active FROM users WHERE id = ?", [$_SESSION['user']['id']]);
    if (!$fresh || !(int)$fresh['active']) {
        unset($_SESSION['user']);
    } else {
        $_SESSION['user'] = $fresh;
    }
}

function user(): ?array
{
    return $_SESSION['user'] ?? null;
}
function uid(): ?int
{
    return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
}
function can(string $perm): bool
{
    $u = user();
    return $u && in_array($u['role'], PERMS[$perm] ?? [], true);
}
function require_login(): void
{
    if (!user()) {
        if (is_api()) fail('Session expired. Mag-login ulit.', 401);
        redirect('login.php');
    }
}
function require_perm(string $perm): void
{
    require_login();
    if (!can($perm)) {
        if (is_api()) fail('Access denied. Wala kang permiso para dito.', 403);
        http_response_code(403);
        $pageTitle = 'Access Denied';
        include __DIR__ . '/header.php';
        echo '<div class="card center"><h2>🔒 Access Denied</h2><p>Wala kang permiso na buksan ang page na ito.</p><a class="btn" href="dashboard.php">Back to Dashboard</a></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
}

function log_activity(string $action, string $details = '', ?int $userId = null): void
{
    q("INSERT INTO activity_logs (user_id, action, details, ip) VALUES (?,?,?,?)",
        [$userId ?? uid(), $action, $details, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
}

/** Returns manager/admin user row if PIN is valid, else null */
function verify_manager_pin(string $pin): ?array
{
    $pin = trim($pin);
    if ($pin === '') return null;
    foreach (all("SELECT id, full_name, role, pin_hash FROM users WHERE active = 1 AND role IN ('admin','manager') AND pin_hash IS NOT NULL") as $m) {
        if (password_verify($pin, $m['pin_hash'])) return $m;
    }
    return null;
}
