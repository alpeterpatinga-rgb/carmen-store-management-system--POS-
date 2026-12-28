<?php
require __DIR__ . '/includes/app.php';

$msg = ''; $good = false;
$tab = (($_GET['tab'] ?? '') === 'register') ? 'register' : 'login';
$next = (($_GET['next'] ?? '') === 'admin/') ? 'admin/' : 'store.php';

try {
    if (user()) redirect($next);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_require();
        $action = $_POST['action'] ?? '';

        if ($action === 'login') {
            $tab = 'login';
            if (($_SESSION['lock_until'] ?? 0) > time()) {
                $msg = 'Too many attempts. Wait a few minutes and try again.';
            } else {
                $id = trim($_POST['identity'] ?? '');
                $s = db()->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
                $s->execute([$id, $id]);
                $row = $s->fetch();
                if (!$row || !password_verify((string)($_POST['password'] ?? ''), $row['password_hash'])) {
                    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
                    if ($_SESSION['fails'] >= 5) { $_SESSION['lock_until'] = time() + 300; $_SESSION['fails'] = 0; }
                    $msg = 'Incorrect username/email or password.';
                } elseif ($row['status'] === 'pending') {
                    $msg = 'Your account is waiting for administrator approval.';
                } elseif ($row['status'] === 'disabled') {
                    $msg = 'This account has been disabled. Contact an administrator.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['uid'] = (int)$row['id'];
                    $_SESSION['fails'] = 0;
                    redirect($next);
                }
            }
        } elseif ($action === 'register') {
            $tab = 'register';
            $name = trim($_POST['full_name'] ?? ''); $un = trim($_POST['username'] ?? ''); $em = trim($_POST['email'] ?? '');
            $pw = (string)($_POST['password'] ?? ''); $cf = (string)($_POST['confirm'] ?? '');
            if ($name === '' || !filter_var($em, FILTER_VALIDATE_EMAIL)) $msg = 'Enter your full name and a valid email address.';
            elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $un)) $msg = 'Usernames need 3+ characters: letters, numbers, dots, dashes or underscores.';
            elseif (strlen($pw) < 6) $msg = 'Password must be at least 6 characters.';
            elseif ($pw !== $cf) $msg = 'Passwords do not match.';
            else {
                $dup = db()->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
                $dup->execute([$un, $em]);
                if ($dup->fetch()) {
                    $msg = 'Username or email is already registered.';
                } else {
                    $first = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
                    db()->prepare('INSERT INTO users (full_name, username, email, password_hash, role, status) VALUES (?,?,?,?,?,?)')
                        ->execute([$name, $un, $em, password_hash($pw, PASSWORD_DEFAULT), $first ? 'Administrator' : 'Cashier', $first ? 'active' : 'pending']);
                    if ($first) {
                        session_regenerate_id(true);
                        $_SESSION['uid'] = (int)db()->lastInsertId();
                        redirect('admin/');
                    }
                    $tab = 'login'; $good = true;
                    $msg = 'Account created. An administrator needs to approve it before you can log in.';
                }
            }
        }
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $msg = 'Cannot reach the database. Check includes/config.php and make sure MySQL is running and schema.sql is imported.';
}
$store = setting('store_name', 'Carmen Store');
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="theme-color" content="#243b63">
  <title><?= $tab === 'register' ? 'Register' : 'Log in' ?> · <?= e($store) ?></title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <section class="auth-screen">
    <div class="auth-card">
      <div class="auth-brand"><img class="brand-mark" src="assets/store-logo.png" alt=""><div><strong><?= e($store) ?></strong><small>Management System</small></div></div>
      <div class="auth-tabs">
        <a class="auth-tab<?= $tab === 'login' ? ' active' : '' ?>" href="login.php?next=<?= e($next) ?>">Login</a>
        <a class="auth-tab<?= $tab === 'register' ? ' active' : '' ?>" href="login.php?tab=register&amp;next=<?= e($next) ?>">Register</a>
      </div>
      <?php if ($tab === 'login'): ?>
      <form method="post" class="auth-form" action="login.php?next=<?= e($next) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <h1>Sign in to your account</h1><p class="auth-subtitle">Enter your account details to open your store workspace.</p>
        <label for="identity">Username or email</label><input id="identity" name="identity" required autocomplete="username" autofocus>
        <label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password">
        <button class="btn btn-primary auth-submit" type="submit">Log in</button>
        <p class="auth-message<?= $good ? ' success' : '' ?>"><?= e($msg) ?></p>
      </form>
      <?php else: ?>
      <form method="post" class="auth-form" action="login.php?tab=register&amp;next=<?= e($next) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="register">
        <h1>Register staff account</h1><p class="auth-subtitle">New accounts are reviewed by an administrator before they can log in.</p>
        <label for="full_name">Full name</label><input id="full_name" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>">
        <label for="username">Username</label><input id="username" name="username" required minlength="3" value="<?= e($_POST['username'] ?? '') ?>">
        <label for="email">Email address</label><input id="email" name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>">
        <label for="rpw">Password</label><input id="rpw" name="password" type="password" required minlength="6" autocomplete="new-password" placeholder="At least 6 characters">
        <label for="confirm">Confirm password</label><input id="confirm" name="confirm" type="password" required autocomplete="new-password">
        <button class="btn btn-primary auth-submit" type="submit">Create account</button>
        <p class="auth-message"><?= e($msg) ?></p>
      </form>
      <?php endif; ?>
      <p class="auth-footnote"><a href="index.php">Back to the front page</a></p>
    </div>
  </section>
</body>
</html>
