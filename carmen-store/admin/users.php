<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $do = $_POST['do'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($do === 'add') {
        $name = trim($_POST['full_name'] ?? ''); $un = trim($_POST['username'] ?? ''); $em = trim($_POST['email'] ?? ''); $pw = (string)($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? '') === 'Administrator' ? 'Administrator' : 'Cashier';
        if ($name === '' || !filter_var($em, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $un) || strlen($pw) < 6) {
            flash('Check the form: a name, a valid email, a username (3+ letters/numbers) and a password of 6+ characters are required.', 'err');
        } else {
            try {
                $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role, status) VALUES (?,?,?,?,?, 'active')")
                    ->execute([$name, $un, $em, password_hash($pw, PASSWORD_DEFAULT), $role]);
                flash("Account created for $name.");
            } catch (PDOException $ex) {
                flash($ex->getCode() === '23000' ? 'That username or email is already registered.' : 'Could not create the account.', 'err');
            }
        }
    } elseif ($id === (int)$me['id'] && in_array($do, ['disable', 'delete', 'role'], true)) {
        flash('You cannot change your own role, disable yourself or delete yourself.', 'err');
    } elseif ($do === 'approve' || $do === 'enable') {
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$id]); flash('Account is active.');
    } elseif ($do === 'disable') {
        $pdo->prepare("UPDATE users SET status = 'disabled' WHERE id = ?")->execute([$id]); flash('Account disabled.');
    } elseif ($do === 'role') {
        $role = ($_POST['role'] ?? '') === 'Administrator' ? 'Administrator' : 'Cashier';
        $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]); flash("Role changed to $role.");
    } elseif ($do === 'password') {
        $pw = (string)($_POST['password'] ?? '');
        if (strlen($pw) < 6) flash('Password must be at least 6 characters.', 'err');
        else { $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]); flash('Password updated.'); }
    } elseif ($do === 'delete') {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]); flash('Account deleted. Their past sales are kept.');
    }
    redirect('users.php');
}

$users = $pdo->query("SELECT * FROM users ORDER BY FIELD(status,'pending','active','disabled'), created_at")->fetchAll();
admin_head($me, 'Staff accounts', 'users');
?>
<div class="page-intro"><div><h1>Staff accounts</h1><p>Approve new registrations, set roles and reset passwords. Administrators can open this panel and edit products; cashiers use the POS.</p></div></div>

<details class="panel add-panel">
  <summary>＋ Add a staff account</summary>
  <form method="post" class="admin-form">
    <?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="form-field"><label for="a1">Full name</label><input id="a1" name="full_name" required></div>
    <div class="form-field"><label for="a2">Username</label><input id="a2" name="username" required minlength="3"></div>
    <div class="form-field"><label for="a3">Email</label><input id="a3" name="email" type="email" required></div>
    <div class="form-field"><label for="a4">Temporary password</label><input id="a4" name="password" type="password" required minlength="6" autocomplete="new-password"></div>
    <div class="form-field"><label for="a5">Role</label><select id="a5" name="role"><option>Cashier</option><option>Administrator</option></select></div>
    <div class="form-actions"><button class="btn btn-primary">Create account</button></div>
  </form>
</details>

<div class="panel">
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Contact</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; $badge = ['active' => 'green', 'pending' => 'amber', 'disabled' => 'red'][$u['status']]; ?>
      <tr>
        <td><b><?= e($u['full_name']) ?></b><?= $self ? ' <span class="muted">(you)</span>' : '' ?><div class="muted">@<?= e($u['username']) ?> · joined <?= e(date('M j, Y', strtotime($u['created_at']))) ?></div></td>
        <td><?= e($u['email']) ?></td>
        <td>
          <?php if ($self): ?><?= e($u['role']) ?>
          <?php else: ?>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <select name="role" class="form-control mini" aria-label="Role for <?= e($u['full_name']) ?>"><?php foreach (['Cashier', 'Administrator'] as $r): ?><option<?= $u['role'] === $r ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
              <button class="action-btn">Save</button></form>
          <?php endif; ?>
        </td>
        <td><span class="soft-badge <?= $badge ?>"><?= e(ucfirst($u['status'])) ?></span></td>
        <td><div class="row-actions">
          <?php if ($u['status'] === 'pending') echo act((int)$u['id'], 'approve', 'Approve'); ?>
          <?php if (!$self && $u['status'] === 'active') echo act((int)$u['id'], 'disable', 'Disable', 'action-btn danger', 'Disable this account?'); ?>
          <?php if ($u['status'] === 'disabled') echo act((int)$u['id'], 'enable', 'Enable'); ?>
          <details class="pw"><summary class="action-btn">Reset password</summary>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <input name="password" type="password" minlength="6" required placeholder="New password" class="form-control mini" autocomplete="new-password"><button class="action-btn">Set</button></form>
          </details>
          <?php if (!$self) echo act((int)$u['id'], 'delete', 'Delete', 'action-btn danger', 'Delete this account? Their past sales are kept.'); ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php admin_foot();
