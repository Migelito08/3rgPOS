<?php
require_once __DIR__ . '/inc/auth.php';
require_perm('users');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'save') {
    $id = (int)post('id');
    $un = post('username');
    $fn = post('full_name');
    $role = isset(ROLES[post('role')]) ? post('role') : 'cashier';
    $pw = (string)($_POST['password'] ?? '');
    $pin = trim((string)($_POST['pin'] ?? ''));
    $active = !empty($_POST['active']) ? 1 : 0;

    if ($un === '' || $fn === '') { flash('error', 'Required ang Username at Full Name.'); redirect('users.php'); }
    if ($id === uid() && (!$active || $role !== 'admin')) {
        flash('error', 'Hindi pwedeng i-deactivate o alisin ang sariling Admin role.');
        redirect('users.php');
    }

    try {
        if ($id) {
            q("UPDATE users SET username=?, full_name=?, role=?, active=? WHERE id=?", [$un, $fn, $role, $active, $id]);
            if ($pw !== '') q("UPDATE users SET password_hash=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $id]);
            if ($pin !== '') q("UPDATE users SET pin_hash=? WHERE id=?", [password_hash($pin, PASSWORD_DEFAULT), $id]);
            log_activity('user_edit', "Edited user #$id ($un · $role)");
            flash('success', "User $un updated.");
        } else {
            if ($pw === '') { flash('error', 'Required ang password para sa bagong user.'); redirect('users.php?new=1'); }
            q("INSERT INTO users (username, password_hash, full_name, role, pin_hash, active) VALUES (?,?,?,?,?,?)",
                [$un, password_hash($pw, PASSWORD_DEFAULT), $fn, $role, $pin !== '' ? password_hash($pin, PASSWORD_DEFAULT) : null, $active]);
            log_activity('user_add', "Added user $un ($role)");
            flash('success', "User $un created.");
        }
    } catch (Throwable $ex) {
        flash('error', 'Error: ' . $ex->getMessage());
    }
    redirect('users.php');
}

$showForm = isset($_GET['new']) || isset($_GET['edit']);
$edit = isset($_GET['edit']) ? one("SELECT * FROM users WHERE id = ?", [(int)get('edit')]) : null;
$rows = all("SELECT id, username, full_name, role, (pin_hash IS NOT NULL) has_pin, active, last_login, created_at FROM users ORDER BY active DESC, id");

$pageTitle = 'Users & Staff (RBAC)';
include __DIR__ . '/inc/header.php';
?>
<?php if ($showForm): ?>
<div class="card">
  <div class="card-head"><h3><?= $edit ? 'Edit User: ' . e($edit['username']) : '✚ New Staff Account' ?></h3><a class="btn btn-sm btn-light" href="users.php">Cancel</a></div>
  <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Username *</label><input type="text" name="username" required value="<?= e($edit['username'] ?? '') ?>"></div>
      <div><label>Full Name *</label><input type="text" name="full_name" required value="<?= e($edit['full_name'] ?? '') ?>"></div>
      <div><label>Role / Access Level *</label><select name="role">
        <?php foreach (ROLES as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['role'] ?? 'cashier') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div><label>Password <?= $edit ? '(leave blank to keep)' : '*' ?></label><input type="password" name="password" <?= $edit ? '' : 'required' ?>></div>
      <div><label>Manager PIN (para sa Admin/Manager void & refund)</label><input type="password" name="pin" maxlength="8" placeholder="<?= $edit ? 'leave blank to keep' : '4-8 digits' ?>"></div>
    </div>
    <label class="check mt"><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label>
    <button class="btn btn-success mt">💾 Save User</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h3>Staff Accounts</h3><a href="users.php?new=1" class="btn">✚ Add Staff</a></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>ID</th><th>Username</th><th>Full Name</th><th>Role</th><th>Manager PIN</th><th>Last Login</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td>#<?= (int)$r['id'] ?></td><td><b><?= e($r['username']) ?></b></td><td><?= e($r['full_name']) ?></td>
        <td><span class="badge badge-info"><?= e(ROLES[$r['role']] ?? $r['role']) ?></span></td>
        <td><?= $r['has_pin'] ? '✅ Set' : '<span class="muted">—</span>' ?></td>
        <td class="nowrap muted"><?= e($r['last_login'] ?? 'Never') ?></td>
        <td><?= $r['active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-danger">Disabled</span>' ?></td>
        <td><a class="btn btn-sm btn-light" href="users.php?edit=<?= $r['id'] ?>">Edit</a></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="alert alert-info mt" style="margin-bottom:0">
    <b>Role-Based Access Control (RBAC):</b>
    <b>Admin/Owner</b> = full access; <b>Store Manager</b> = dashboard, cashier, customers, product inventory, stock levels, sales & profit, activity logs, void/refund PIN;
    <b>Cashier</b> = dashboard, cashier, customers/utang (walang access sa cost price at profit);
    <b>Inventory Clerk</b> = dashboard, product inventory, stock levels (walang access sa cost/profit reports).
  </div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
