<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['do'] ?? '') === 'void') {
        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE'); $s->execute([$id]); $sale = $s->fetch();
            if (!$sale || $sale['voided_at'] !== null) throw new RuntimeException('That sale was already voided or does not exist.');
            if ($sale['payment'] === 'Credit' && (float)$sale['balance'] !== (float)$sale['total']) throw new RuntimeException('This credit sale already has payments applied, so it cannot be voided.');
            $pdo->prepare('UPDATE products p JOIN sale_items i ON i.product_id = p.id SET p.stock = p.stock + i.qty WHERE i.sale_id = ?')->execute([$id]);
            $pdo->prepare('UPDATE sales SET voided_at = NOW(), balance = 0 WHERE id = ?')->execute([$id]);
            $pdo->commit();
            flash('Receipt ' . 'CS-' . (1000 + $id) . ' voided and its items returned to stock.');
        } catch (RuntimeException $ex) { $pdo->rollBack(); flash($ex->getMessage(), 'err'); }
        catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    }
    redirect('sales.php?' . http_build_query(array_filter(['from' => $_POST['from'] ?? '', 'to' => $_POST['to'] ?? '', 'pay' => $_POST['pay'] ?? ''])));
}

$from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? ''; $pay = $_GET['pay'] ?? '';
$where = []; $args = [];
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'DATE(s.created_at) >= ?'; $args[] = $from; } else $from = '';
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'DATE(s.created_at) <= ?'; $args[] = $to; } else $to = '';
if (in_array($pay, ['Cash', 'Credit'], true)) { $where[] = 's.payment = ?'; $args[] = $pay; } else $pay = '';
$sql = "SELECT s.*, u.full_name AS cashier, c.name AS customer_name,
        (SELECT GROUP_CONCAT(CONCAT(name, ' × ', qty) SEPARATOR ', ') FROM sale_items WHERE sale_id = s.id) AS items
        FROM sales s LEFT JOIN users u ON u.id = s.user_id LEFT JOIN customers c ON c.id = s.customer_id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.created_at DESC, s.id DESC LIMIT 300';
$st = $pdo->prepare($sql); $st->execute($args); $rows = $st->fetchAll();
$sum = 0; $n = 0;
foreach ($rows as $r) if ($r['voided_at'] === null) { $sum += (float)$r['total']; $n++; }

admin_head($me, 'Sales', 'sales');
?>
<div class="page-intro"><div><h1>Sales</h1><p>Every receipt, newest first (up to 300). Voiding a receipt puts its items back in stock.</p></div></div>
<div class="kpi-grid two"><article class="kpi-card"><div class="kpi-top"><span>Sales in view</span><span class="kpi-icon green">₱</span></div><strong><?= peso($sum) ?></strong><small class="muted">Voided receipts not counted</small></article>
<article class="kpi-card"><div class="kpi-top"><span>Receipts in view</span><span class="kpi-icon blue">▤</span></div><strong><?= $n ?></strong><small class="muted">Matching the filters</small></article></div>
<div class="panel">
  <form class="toolbar filters-toolbar" method="get">
    <div class="filter-pair"><label>From <input class="form-control" type="date" name="from" value="<?= e($from) ?>"></label><label>To <input class="form-control" type="date" name="to" value="<?= e($to) ?>"></label>
    <label>Payment <select class="form-control" name="pay"><option value="">All methods</option><option<?= $pay === 'Cash' ? ' selected' : '' ?>>Cash</option><option<?= $pay === 'Credit' ? ' selected' : '' ?>>Credit</option></select></label></div>
    <div class="row-actions"><button class="btn btn-primary btn-small">Apply</button><a class="btn btn-light btn-small" href="sales.php">Reset</a></div>
  </form>
  <div class="table-wrap"><table>
    <thead><tr><th>Receipt</th><th>Date and time</th><th>Cashier</th><th>Customer</th><th>Items</th><th>Payment</th><th class="right">Total</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $void = $r['voided_at'] !== null; $canVoid = !$void && ($r['payment'] === 'Cash' || (float)$r['balance'] === (float)$r['total']); ?>
      <tr class="<?= $void ? 'voided' : '' ?>">
        <td class="receipt-id">CS-<?= 1000 + (int)$r['id'] ?></td>
        <td><?= e(date('M j, Y g:i A', strtotime($r['created_at']))) ?></td>
        <td><?= e($r['cashier'] ?: 'Store staff') ?></td>
        <td><?= e($r['customer_name'] ?: 'Walk-in Customer') ?></td>
        <td class="items-cell"><?= e($r['items']) ?></td>
        <td><span class="soft-badge <?= $r['payment'] === 'Cash' ? 'green' : 'amber' ?>"><?= e($r['payment']) ?></span></td>
        <td class="right amount"><?= peso($r['total']) ?></td>
        <td><?php if ($void): ?><span class="soft-badge red">Voided</span>
            <?php elseif ($canVoid): ?>
              <form method="post" class="inline-form" onsubmit="return confirm('Void this receipt and return its items to stock?')"><?= csrf_field() ?><input type="hidden" name="do" value="void"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>"><input type="hidden" name="pay" value="<?= e($pay) ?>"><button class="action-btn danger">Void</button></form>
            <?php else: ?><span class="muted">Has payments</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="no-data">No receipts match these filters.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php admin_foot();
