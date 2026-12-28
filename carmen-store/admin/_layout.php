<?php
require_once __DIR__ . '/../includes/app.php';


function act(int $id, string $do, string $label, string $cls = 'action-btn', string $confirm = ''): string {
    return '<form method="post" class="inline-form"' . ($confirm !== '' ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="' . e($cls) . '">' . e($label) . '</button></form>';
}

function admin_head(array $me, string $title, string $active): void {
    $pending = 0;
    try { $pending = (int)db()->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn(); } catch (Throwable $t) {}
    $nav = [
        'index'    => ['Overview', '▦', 'index.php'],
        'users'    => ['Staff accounts', '♙', 'users.php'],
        'products' => ['Products', '▤', 'products.php'],
        'sales'    => ['Sales', '▧', 'sales.php'],
        'settings' => ['Store settings', '⚙', 'settings.php'],
        'backup'   => ['Backup', '↓', 'backup.php'],
    ];
    $flash = flash();
    $store = setting('store_name', 'Carmen Store');
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="theme-color" content="#243b63">
  <title><?= e($title) ?> · Admin · <?= e($store) ?></title>
  <link rel="stylesheet" href="../css/style.css"><link rel="stylesheet" href="../css/admin.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="brand"><img class="brand-mark" src="../assets/store-logo.png" alt=""><div><strong><?= e($store) ?></strong><small>Admin panel</small></div></div>
    <div class="side-label">MANAGE</div>
    <nav class="nav-menu" aria-label="Admin navigation">
      <?php foreach ($nav as $key => $n): ?>
        <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= $n[2] ?>"><span class="nav-icon"><?= $n[1] ?></span><?= e($n[0]) ?><?php if ($key === 'users' && $pending): ?><span class="nav-tag"><?= $pending ?> new</span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-bottom">
      <nav class="nav-menu">
        <a class="nav-link" href="../store.php"><span class="nav-icon">▣</span>Open POS</a>
        <a class="nav-link" href="../index.php"><span class="nav-icon">⌂</span>Public front page</a>
      </nav>
      <div class="sidebar-foot"><?= e($store) ?> · Admin</div>
    </div>
  </aside>
  <main class="main-area">
    <header class="topbar">
      <button class="mobile-menu" id="menuToggle" type="button" aria-label="Toggle navigation">☰</button>
      <div class="topbar-title"><strong><?= e($title) ?></strong></div>
      <div class="topbar-tools">
        <div class="user-chip"><span class="avatar"><?= e(strtoupper(substr($me['full_name'], 0, 1))) ?></span><span><b><?= e($me['full_name']) ?></b><small><?= e($me['role']) ?></small></span></div>
        <a class="btn btn-light btn-small" href="../logout.php">Log out</a>
      </div>
    </header>
    <div class="content-wrap">
      <?php if ($flash): ?><div class="flash <?= $flash[1] === 'err' ? 'err' : 'ok' ?>" role="status"><?= e($flash[0]) ?></div><?php endif; ?>
<?php
}

function admin_foot(): void {
?>
    </div>
  </main>
</div>
<script>document.getElementById('menuToggle').addEventListener('click',function(){document.getElementById('sidebar').classList.toggle('open')});</script>
</body>
</html>
<?php
}
