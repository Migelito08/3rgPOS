<?php
require_once __DIR__ . '/inc/auth.php';
if (user()) redirect(can('pos') && user()['role'] === 'cashier' ? 'pos.php' : 'dashboard.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $un = post('username');
    $pw = (string)($_POST['password'] ?? '');
    // simple brute-force throttle per session
    $_SESSION['login_fail'] = $_SESSION['login_fail'] ?? 0;
    if ($_SESSION['login_fail'] >= 5 && time() - ($_SESSION['login_last'] ?? 0) < 60) {
        $err = 'Masyadong maraming maling attempt. Maghintay ng 1 minuto.';
    } else {
        $u = one("SELECT * FROM users WHERE username = ? AND active = 1", [$un]);
        if ($u && password_verify($pw, $u['password_hash'])) {
            @session_regenerate_id(false);
            $_SESSION['user'] = ['id' => $u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'active' => 1];
            $_SESSION['login_fail'] = 0;
            q("UPDATE users SET last_login = NOW() WHERE id = ?", [$u['id']]);
            log_activity('login', 'Logged in', (int)$u['id']);
            redirect(can('pos') && $u['role'] === 'cashier' ? 'pos.php' : 'dashboard.php');
        }
        $_SESSION['login_fail']++;
        $_SESSION['login_last'] = time();
        $err = 'Maling username o password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · <?= e(setting('store_name', '3RG')) ?></title><link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>"></head>
<body><div class="login-wrap"><form class="login-box" method="post" autocomplete="off">
  <?= csrf_field() ?>
  <div class="center"><span class="logo">3RG</span><h2><?= e(setting('store_name', '3RG')) ?></h2><p class="muted">Point of Sale System</p></div>
  <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
  <div class="form-row"><label>Username</label><input type="text" name="username" required autofocus value="<?= e(post('username')) ?>"></div>
  <div class="form-row"><label>Password</label><input type="password" name="password" required></div>
  <button class="btn btn-block btn-lg">Login</button>
  <p class="center muted mt"><small>3RG POS v<?= APP_VERSION ?></small></p>
</form></div></body></html>
