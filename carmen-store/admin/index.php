<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();

$today = $pdo->query("SELECT COALESCE(SUM(total),0) t, COUNT(*) c FROM sales WHERE voided_at IS NULL AND DATE(created_at) = CURDATE()")->fetch();
$month = $pdo->query("SELECT COALESCE(SUM(total),0) t, COUNT(*) c FROM sales WHERE voided_at IS NULL AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetch();
$owed = (float)$pdo->query("SELECT COALESCE(SUM(balance),0) FROM sales WHERE voided_at IS NULL AND payment = 'Credit'")->fetchColumn();
$lowCount = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE stock <= min_stock')->fetchColumn();
$low = $pdo->query('SELECT name, emoji, stock, min_stock FROM products WHERE stock <= min_stock ORDER BY stock, name LIMIT 8')->fetchAll();
$pending = $pdo->query("SELECT id, full_name, username, created_at FROM users WHERE status = 'pending' ORDER BY created_at")->fetchAll();

$days = [];
for ($i = 6; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = ['t' => 0.0, 'c' => 0];
foreach ($pdo->query("SELECT DATE(created_at) d, SUM(total) t, COUNT(*) c FROM sales WHERE voided_at IS NULL AND created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(created_at)") as $r) {
    if (isset($days[$r['d']])) $days[$r['d']] = ['t' => (float)$r['t'], 'c' => (int)$r['c']];
}
$max = max(1, max(array_column($days, 't')));
$top = $pdo->query("SELECT i.name, SUM(i.qty) q, SUM(i.qty * i.price) r FROM sale_items i JOIN sales s ON s.id = i.sale_id
    WHERE s.voided_at IS NULL AND s.created_at >= CURDATE() - INTERVAL 30 DAY GROUP BY i.name ORDER BY q DESC LIMIT 5")->fetchAll();

admin_head($me, 'Overview', 'index');
?>
<div class="page-intro"><div><h1>Good day, <?= e(explode(' ', $me['full_name'])[0]) ?></h1><p>How the store is doing right now.</p></div></div>

<div class="kpi-grid">
  <article class="kpi-card"><div class="kpi-top"><span>Sales today</span><span class="kpi-icon green">₱</span></div><strong><?= peso($today['t']) ?></strong><small class="muted"><?= (int)$today['c'] ?> transactions</small></article>
  <article class="kpi-card"><div class="kpi-top"><span>Sales this month</span><span class="kpi-icon blue">▤</span></div><strong><?= peso($month['t']) ?></strong><small class="muted"><?= (int)$month['c'] ?> transactions</small></article>
  <article class="kpi-card"><div class="kpi-top"><span>Low stock items</span><span class="kpi-icon amber">!</span></div><strong><?= $lowCount ?></strong><small class="muted">At or below minimum</small></article>
  <article class="kpi-card"><div class="kpi-top"><span>Unpaid customer credit</span><span class="kpi-icon rose">◷</span></div><strong><?= peso($owed) ?></strong><small class="muted">Outstanding utang</small></article>
</div>

<?php if ($pending): ?>
<article class="panel" style="margin-bottom:17px">
  <div class="panel-head"><div><h2>Waiting for approval</h2><p>These people registered and cannot log in yet.</p></div></div>
  <div class="table-wrap"><table><tbody>
    <?php foreach ($pending as $p): ?>
      <tr><td><b><?= e($p['full_name']) ?></b> <span class="muted">@<?= e($p['username']) ?></span></td><td class="right"><div class="row-actions"><?= act((int)$p['id'], 'approve', 'Approve', 'btn btn-success btn-small') ?></div></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</article>
<?php endif; ?>

<div class="dashboard-grid">
  <article class="panel">
    <div class="panel-head"><div><h2>Last 7 days</h2><p>Daily sales total</p></div></div>
    <div class="bars" role="img" aria-label="Daily sales for the last seven days">
      <?php foreach ($days as $d => $v): ?>
        <div class="bar-col"><span class="bar-val"><?= $v['t'] > 0 ? '₱' . number_format($v['t'], 0) : '' ?></span><div class="bar-track"><div class="bar" style="height:<?= round($v['t'] / $max * 100) ?>%"></div></div><span class="bar-day"><?= date('D', strtotime($d)) ?></span></div>
      <?php endforeach; ?>
    </div>
  </article>
  <article class="panel">
    <div class="panel-head"><div><h2>Low stock</h2><p>Restock these soon</p></div><a class="text-btn" href="products.php">Manage products</a></div>
    <div class="alert-list">
      <?php foreach ($low as $p): ?>
        <div class="alert-item"><div class="item-symbol"><?= e($p['emoji']) ?></div><div class="alert-info"><b><?= e($p['name']) ?></b><small><?= (int)$p['stock'] ?> left · minimum <?= (int)$p['min_stock'] ?></small></div></div>
      <?php endforeach; ?>
      <?php if (!$low): ?><div class="empty-note">All products have enough stock.</div><?php endif; ?>
    </div>
  </article>
</div>

<article class="panel" style="margin-top:17px">
  <div class="panel-head"><div><h2>Top sellers</h2><p>Last 30 days, by units sold</p></div></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th class="right">Units</th><th class="right">Revenue</th></tr></thead>
    <tbody>
      <?php foreach ($top as $t): ?><tr><td><b><?= e($t['name']) ?></b></td><td class="right"><?= (int)$t['q'] ?></td><td class="right amount"><?= peso($t['r']) ?></td></tr><?php endforeach; ?>
      <?php if (!$top): ?><tr><td colspan="3" class="no-data">No sales in the last 30 days.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</article>
<?php admin_foot();
