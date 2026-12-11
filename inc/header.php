<?php
// Top Horizontal Navigation Layout (no More button; Profile dropdown card)
$u = user();
$active = $active ?? basename($_SERVER['SCRIPT_NAME']);
$hideTopNav = !empty($hideTopNav);
$alertLow = $u && can('inventory') ? low_stock_count() : 0;

$primaryNav = [
    ['pos.php', 'Cashier (POS)', 'pos', 'pos', 0],
    ['dashboard.php', 'Dashboard', 'dashboard', 'dash', 0],
    ['products.php', 'Product Inventory', 'products', 'box', 0],
    ['inventory.php', 'Stock Levels', 'inventory', 'bars', $alertLow],
    ['customers.php', 'Customers / Utang', 'customers', 'users', 0],
];

$initials = '';
if ($u) {
    foreach (preg_split('/\s+/', trim($u['full_name'])) as $w) {
        if ($w !== '' && $w !== '/') $initials .= strtoupper($w[0]);
        if (strlen($initials) >= 2) break;
    }
}
$empCode = $u ? 'EMP-' . str_pad((string)$u['id'], 3, '0', STR_PAD_LEFT) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e($_SESSION['csrf']) ?>">
<title><?= e(($pageTitle ?? 'Dashboard') . ' · ' . setting('store_name', '3RG')) ?></title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= APP_VERSION ?>">
<script src="assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<?php if ($u): ?>
<?php if (!$hideTopNav): ?>
<header class="topnav">
  <button class="menu-btn" onclick="document.body.classList.toggle('nav-open')" title="Menu">☰</button>
  <a href="dashboard.php" class="nav-brand">
    <span class="logo">3RG</span>
    <div><b><?= e(setting('store_name', '3RG POS')) ?></b><small>POS &amp; Inventory</small></div>
  </a>
  <nav class="nav-links">
    <?php foreach ($primaryNav as $i): if (!can($i[2])) continue; ?>
      <a href="<?= $i[0] ?>" class="<?= $active === $i[0] ? 'active' : '' ?>">
        <?= ic($i[3], 15) ?><span><?= e($i[1]) ?></span>
        <?php if ($i[4] > 0): ?><span class="nav-badge"><?= (int)$i[4] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="nav-right">
    <?php if (can('pos')): ?><a href="pos.php" class="status-pill">Cashier Open</a><?php endif; ?>
    <div class="profile-wrap" id="profileWrap">
      <button type="button" class="profile-btn" onclick="event.stopPropagation();$('#profileWrap').classList.toggle('open')">
        <div class="p-txt"><b><?= e($u['full_name']) ?></b><small><?= e(ROLES[$u['role']] ?? ucfirst($u['role'])) ?></small></div>
        <span class="avatar"><?= e($initials ?: 'U') ?></span>
        <span class="chev"><?= ic('chev', 14) ?></span>
      </button>
      <div class="profile-card" onclick="event.stopPropagation()">
        <div class="profile-head">
          <span class="avatar"><?= e($initials ?: 'U') ?></span>
          <div style="min-width:0">
            <b><?= e($u['full_name']) ?></b>
            <span class="p-sub">@<?= e($u['username']) ?></span>
            <span class="profile-pill"><?= e(ROLES[$u['role']] ?? ucfirst($u['role'])) ?> &bull; <?= e($empCode) ?></span>
          </div>
        </div>
        <div class="profile-links">
          <?php if (can('reports')): ?><a href="reports.php" class="<?= $active === 'reports.php' ? 'active' : '' ?>"><?= ic('trend', 16) ?><span>Sales &amp; Profit</span></a><?php endif; ?>
          <?php if (can('users')): ?><a href="users.php" class="<?= $active === 'users.php' ? 'active' : '' ?>"><?= ic('users', 16) ?><span>Users / Staff</span></a><?php endif; ?>
          <?php if (can('logs')): ?><a href="logs.php" class="<?= $active === 'logs.php' ? 'active' : '' ?>"><?= ic('file', 16) ?><span>Activity Logs</span></a><?php endif; ?>
          <?php if (can('settings')): ?><a href="settings.php" class="<?= $active === 'settings.php' ? 'active' : '' ?>"><?= ic('settings', 16) ?><span>System Settings</span></a><?php endif; ?>
          <button type="button" onclick="$('#profileWrap').classList.remove('open');openModal('pwModal')"><?= ic('lock', 16) ?><span>Change Password</span></button>
        </div>
        <div class="profile-foot">
          <a href="logout.php"><?= ic('logout', 16) ?><span>Log Out of Workstation</span></a>
        </div>
      </div>
    </div>
  </div>
</header>

<!-- Change Password Modal -->
<div class="modal" id="pwModal"><div class="modal-box" style="max-width:420px">
  <div class="modal-head"><h3><?= ic('lock', 16) ?> Change Password</h3><button type="button" class="x" data-close>×</button></div>
  <form id="pwForm">
    <div class="modal-body">
      <div class="form-row"><label>Current Password *</label><input type="password" id="pwCur" required autocomplete="current-password"></div>
      <div class="form-row"><label>New Password *</label><input type="password" id="pwNew" required minlength="4" autocomplete="new-password"></div>
      <div class="form-row"><label>Confirm New Password *</label><input type="password" id="pwCon" required minlength="4" autocomplete="new-password"></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-light" data-close>Cancel</button><button class="btn btn-success">Save Password</button></div>
  </form>
</div></div>

<script>
document.addEventListener('click', () => { const p = document.getElementById('profileWrap'); if (p) p.classList.remove('open'); });
document.getElementById('pwForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await api('api/password.php', { current_password: $('#pwCur').value, new_password: $('#pwNew').value, confirm_password: $('#pwCon').value });
    $('#pwForm').reset(); closeModal('pwModal'); toast('Password updated!', 'success');
  } catch (err) { toast(err.message, 'error'); }
});
</script>
<?php endif; ?>
<main class="<?= $hideTopNav ? '' : 'page-wrap' ?>">
  <?php if (!$hideTopNav): foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?>
    <div class="alert alert-<?= e($t) ?>"><?= e($m) ?></div>
  <?php endforeach; unset($_SESSION['flash']); endif; ?>
<?php endif; ?>
