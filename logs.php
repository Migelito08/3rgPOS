<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('logs');

$from = get('from', date('Y-m-d', strtotime('-7 days')));
$to = get('to', date('Y-m-d'));
$act = get('act');
$uId = (int)get('user');

$where = ["DATE(l.created_at) BETWEEN ? AND ?"];
$p = [$from, $to];
if ($act !== '') { $where[] = 'l.action = ?'; $p[] = $act; }
if ($uId) { $where[] = 'l.user_id = ?'; $p[] = $uId; }

$rows = all("SELECT l.*, u.full_name, u.role FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
             WHERE " . implode(' AND ', $where) . " ORDER BY l.id DESC LIMIT 300", $p);
$actions = all("SELECT DISTINCT action FROM activity_logs ORDER BY action");
$users = all("SELECT id, full_name FROM users ORDER BY full_name");

$pageTitle = 'Activity Logs (Audit Trail)';
include __DIR__ . '/inc/header.php';
?>
<div class="card">
  <form class="filters" method="get">
    <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div><label>Action</label><select name="act"><option value="">All Actions</option>
      <?php foreach ($actions as $a): ?><option value="<?= e($a['action']) ?>" <?= $act === $a['action'] ? 'selected' : '' ?>><?= e($a['action']) ?></option><?php endforeach; ?></select></div>
    <div><label>Staff</label><select name="user"><option value="">All Staff</option>
      <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $uId === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
    <button class="btn">Filter</button>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date/Time</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= e($r['created_at']) ?></td>
        <td><b><?= e($r['full_name'] ?? 'System') ?></b><?= $r['role'] ? ' <small>(' . e($r['role']) . ')</small>' : '' ?></td>
        <td><span class="badge"><?= e($r['action']) ?></span></td>
        <td><?= e($r['details']) ?></td>
        <td class="muted"><?= e($r['ip']) ?></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="center muted">Walang logs.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
