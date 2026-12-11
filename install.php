<?php
// ============================================================
//  3RG POS - Database Installer (Clean, No Hardcoded Dummy Data)
// ============================================================
require_once __DIR__ . '/config.php';

$msg = [];
$done = false;
$error = null;

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote(DB_NAME) . " AND table_name = 'users'")->fetchColumn();
} catch (PDOException $ex) {
    $error = 'Hindi maka-connect sa MySQL: ' . $ex->getMessage() . ' — Siguraduhing naka-start ang MySQL (XAMPP Control Panel) at tama ang config.php.';
}

if (!$error && $exists) {
    $error = 'Naka-install na ang 3RG POS (database "' . DB_NAME . '"). Para mag-reinstall, i-drop muna ang database sa phpMyAdmin.';
}

if (!$error && ($_SERVER['REQUEST_METHOD'] === 'POST')) {
    try {
        $store      = trim($_POST['store_name'] ?? '') ?: '3RG';
        $address    = trim($_POST['store_address'] ?? '');
        $tin        = trim($_POST['store_tin'] ?? '');
        $phone      = trim($_POST['store_phone'] ?? '');
        $adminUser  = trim($_POST['admin_user'] ?? '') ?: 'admin';
        $adminName  = trim($_POST['admin_name'] ?? '') ?: 'Owner / Admin';
        $adminPass  = trim($_POST['admin_pass'] ?? '');
        $adminPin   = trim($_POST['admin_pin'] ?? '');
        if ($adminPass === '' || $adminPin === '') {
            throw new Exception('Required ang Admin Password at Manager PIN.');
        }

        try {
            $pdo->exec("USE `" . DB_NAME . "`");
        } catch (PDOException $e) {
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `" . DB_NAME . "`");
        }
        $sql = file_get_contents(__DIR__ . '/sql/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $pdo->exec($stmt);
        $msg[] = 'Database & tables created.';

        $ins = fn($sql, $p = []) => $pdo->prepare($sql)->execute($p);

        // ---- System Settings ----
        $settings = [
            'store_name' => $store,
            'store_address' => $address,
            'store_tin' => $tin,
            'store_phone' => $phone,
            'store_email' => '',
            'vat_registered' => '1',
            'vat_rate' => '12',
            'senior_discount' => '20',
            'receipt_prefix' => 'OR-',
            'receipt_footer' => 'Salamat po sa pagbili!',
            'allow_negative_stock' => '0',
            'slow_moving_days' => '30',
        ];
        foreach ($settings as $k => $v) $ins("INSERT INTO settings (k, v) VALUES (?, ?)", [$k, $v]);

        // ---- Lookup Tables ----
        foreach ([
            ['cash', 'Cash', 0, 0, 1],
            ['gcash', 'GCash', 1, 0, 2],
            ['maya', 'Maya', 1, 0, 3],
            ['bank', 'Bank Transfer', 1, 0, 4],
            ['card', 'Credit/Debit Card', 1, 0, 5],
            ['charge', 'Charge / Utang', 0, 1, 6],
        ] as $pm) {
            $ins("INSERT INTO payment_methods (code, label, requires_ref, is_credit, sort_order) VALUES (?,?,?,?,?)", $pm);
        }

        foreach ([
            ['damaged', 'Damaged / Sira', 0, 1],
            ['wet', 'Nabasa', 0, 2],
            ['expired', 'Expired / Natuyo', 0, 3],
            ['internal_use', 'Ginamit sa tindahan', 0, 4],
            ['lost', 'Lost / Nawala', 0, 5],
            ['count_correction', 'Count Correction (+/-)', 1, 6],
            ['other', 'Other', 0, 7],
        ] as $at) {
            $ins("INSERT INTO adjustment_types (code, label, allow_add, sort_order) VALUES (?,?,?,?)", $at);
        }

        foreach ([
            ['individual', 'Individual', 1],
            ['school', 'School', 2],
            ['company', 'Company', 3],
            ['office', 'Office', 4],
            ['government', 'Government', 5],
        ] as $ct) {
            $ins("INSERT INTO customer_types (code, label, sort_order) VALUES (?,?,?)", $ct);
        }

        // ---- Initial Admin User ----
        $ins("INSERT INTO users (username, password_hash, full_name, role, pin_hash) VALUES (?,?,?,?,?)",
            [$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), $adminName, 'admin', password_hash($adminPin, PASSWORD_DEFAULT)]);
        $ins("INSERT INTO activity_logs (user_id, action, details, ip) VALUES (1, 'install', 'Clean database installed', ?)", [$_SERVER['REMOTE_ADDR'] ?? 'cli']);

        $msg[] = 'Admin account created. Walang dummy data — handa na para sa iyong totoong inventory.';
        $done = true;
    } catch (Throwable $ex) {
        $error = 'Install failed: ' . $ex->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install 3RG POS</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body><div class="login-wrap"><div class="login-box" style="max-width:460px">
  <div class="center"><span class="logo">3RG</span><h2>POS System Installer</h2></div>
  <?php if ($done): ?>
    <div class="alert alert-success"><b>Installation complete!</b><br><?= htmlspecialchars(implode(' ', $msg)) ?></div>
    <p><b>Username:</b> <?= htmlspecialchars($adminUser) ?> &nbsp; <b>Manager PIN:</b> <?= htmlspecialchars($adminPin) ?></p>
    <div class="alert alert-warn">Para sa security, i-delete o i-rename ang <b>install.php</b> pagkatapos.</div>
    <a href="login.php" class="btn btn-block btn-lg">Go to Login →</a>
  <?php elseif ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <a href="login.php" class="btn btn-light btn-block">Go to Login</a>
  <?php else: ?>
    <p class="muted">Database: <b><?= htmlspecialchars(DB_NAME) ?></b> @ <?= htmlspecialchars(DB_HOST) ?> (i-edit sa config.php)</p>
    <form method="post">
      <div class="form-row"><label>Store Name *</label><input type="text" name="store_name" value="3RG" required></div>
      <div class="form-row"><label>Business Address</label><input type="text" name="store_address" placeholder="Optional — pwedeng i-edit sa Settings"></div>
      <div class="form-grid">
        <div><label>TIN</label><input type="text" name="store_tin" placeholder="Optional"></div>
        <div><label>Phone</label><input type="text" name="store_phone" placeholder="Optional"></div>
      </div>
      <div class="form-grid mt">
        <div><label>Admin Username *</label><input type="text" name="admin_user" value="admin" required></div>
        <div><label>Admin Full Name *</label><input type="text" name="admin_name" value="Owner / Admin" required></div>
        <div><label>Admin Password *</label><input type="password" name="admin_pass" required placeholder="Ilagay ang password"></div>
        <div><label>Manager PIN *</label><input type="password" name="admin_pin" maxlength="8" required placeholder="4-8 digits"></div>
      </div>
      <button class="btn btn-block btn-lg mt">Install Clean Database</button>
    </form>
  <?php endif; ?>
</div></div></body></html>
