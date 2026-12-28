<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $do = $_POST['do'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($do === 'save') {
        $name = trim($_POST['name'] ?? ''); $cat = trim($_POST['category'] ?? '');
        $cost = round((float)($_POST['cost'] ?? 0), 2); $sell = round((float)($_POST['selling'] ?? 0), 2);
        $stock = (int)($_POST['stock'] ?? 0); $min = (int)($_POST['min_stock'] ?? 0);
        $vals = [mb_substr($name, 0, 120), $cat !== '' ? mb_substr($cat, 0, 50) : 'Other', $cost, $sell, $stock, $min,
                 mb_substr(trim($_POST['barcode'] ?? ''), 0, 60), mb_substr(trim($_POST['emoji'] ?? '') ?: '📦', 0, 16)];
        if ($name === '' || $cost < 0 || $sell < 0 || $stock < 0 || $min < 0) {
            flash('Enter a product name. Prices and stock cannot be negative.', 'err');
            redirect('products.php' . ($id ? "?edit=$id" : ''));
        }
        if ($id) {
            $pdo->prepare('UPDATE products SET name=?, category=?, cost=?, selling=?, stock=?, min_stock=?, barcode=?, emoji=? WHERE id=?')->execute(array_merge($vals, [$id]));
            $msg = 'Product updated.'; $pid = $id;
        } else {
            $pdo->prepare('INSERT INTO products (name, category, cost, selling, stock, min_stock, barcode, emoji) VALUES (?,?,?,?,?,?,?,?)')->execute($vals);
            $msg = 'Product added.'; $pid = (int)$pdo->lastInsertId();
        }
        // Photo: upload a new one, or remove the current one.
        $cur = $pdo->prepare('SELECT image FROM products WHERE id = ?'); $cur->execute([$pid]);
        $old = $cur->fetchColumn() ?: null; $type = 'ok';
        try {
            if (!empty($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $new = save_product_image($_FILES['image'], $old);
                $pdo->prepare('UPDATE products SET image = ? WHERE id = ?')->execute([$new, $pid]);
            } elseif (!empty($_POST['remove_image']) && $old) {
                delete_product_image($old);
                $pdo->prepare('UPDATE products SET image = NULL WHERE id = ?')->execute([$pid]);
            }
        } catch (RuntimeException $ex) { $msg .= ' The photo was not saved: ' . $ex->getMessage(); $type = 'err'; }
        flash($msg, $type);
    } elseif ($do === 'delete') {
        $cur = $pdo->prepare('SELECT image FROM products WHERE id = ?'); $cur->execute([$id]);
        delete_product_image($cur->fetchColumn() ?: null);
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        flash('Product deleted. Past sales keep its name and price.');
    } elseif ($do === 'delete_all') {
        $images = $pdo->query('SELECT image FROM products WHERE image IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
        try {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM products');
            $pdo->commit();
            foreach ($images as $image) delete_product_image($image ?: null);
            flash('All products deleted. Past sales keep their names and prices.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Could not delete all products. Try again.', 'err');
        }
    }
    redirect('products.php');
}

$edit = null;
if (isset($_GET['edit'])) { $s = $pdo->prepare('SELECT * FROM products WHERE id = ?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: null; }
$q = trim($_GET['q'] ?? '');
$stock = $_GET['stock'] ?? 'all';
if (!in_array($stock, ['all', 'in', 'low', 'out'], true)) $stock = 'all';
$where = '(name LIKE ? OR category LIKE ? OR barcode LIKE ?)';
$params = ['%' . $q . '%', '%' . $q . '%', '%' . $q . '%'];
if ($stock === 'out') {
    $where .= ' AND stock <= 0';
} elseif ($stock === 'low') {
    $where .= ' AND stock > 0 AND stock <= min_stock';
} elseif ($stock === 'in') {
    $where .= ' AND stock > min_stock';
}
$st = $pdo->prepare("SELECT * FROM products WHERE $where ORDER BY category, name");
$st->execute($params);
$list = $st->fetchAll();
$allProducts = $pdo->query('SELECT id, name, category, cost, selling, stock, min_stock FROM products ORDER BY category, name')->fetchAll();
$total = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$cats = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$v = $edit ?: ['id' => 0, 'name' => '', 'category' => '', 'cost' => '0', 'selling' => '0', 'stock' => '0', 'min_stock' => '5', 'barcode' => '', 'emoji' => '📦', 'image' => null];

admin_head($me, 'Products', 'products');
?>
<div class="page-intro">
  <div><h1>Products</h1><p>Prices and stock you set here appear in the POS and on the public price board.</p></div>
  <div class="button-group product-print-group">
    <button type="button" class="btn btn-light btn-small" data-print-stock="all">Print All Stock</button>
    <button type="button" class="btn btn-light btn-small" data-print-stock="in">Print In Stock</button>
    <button type="button" class="btn btn-light btn-small" data-print-stock="low">Print Low Stock</button>
    <button type="button" class="btn btn-light btn-small" data-print-stock="out">Print Out of Stock</button>
  </div>
</div>
<div class="page-actions">
  <form method="post" class="inline-form" onsubmit="return confirm('Delete ALL <?= $total ?> products? Past sales will keep their names and prices.')"><?= csrf_field() ?><input type="hidden" name="do" value="delete_all"><button class="btn btn-danger btn-small"<?= $total === 0 ? ' disabled' : '' ?>>Delete all products</button></form>
</div>

<details class="panel add-panel"<?= $edit ? ' open' : '' ?>>
  <summary><?= $edit ? 'Editing: ' . e($edit['name']) : '＋ Add a product' ?></summary>
  <form method="post" class="admin-form" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
    <div class="form-field"><label for="p1">Product name</label><input id="p1" name="name" required value="<?= e($v['name']) ?>"></div>
    <div class="form-field"><label for="p2">Category</label><input id="p2" name="category" list="cats" required value="<?= e($v['category']) ?>"><datalist id="cats"><?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
    <div class="form-field"><label for="p3">Cost price (₱)</label><input id="p3" name="cost" type="number" min="0" step="0.01" required value="<?= e($v['cost']) ?>"></div>
    <div class="form-field"><label for="p4">Selling price (₱)</label><input id="p4" name="selling" type="number" min="0" step="0.01" required value="<?= e($v['selling']) ?>"></div>
    <div class="form-field"><label for="p5">Current stock</label><input id="p5" name="stock" type="number" min="0" required value="<?= e($v['stock']) ?>"></div>
    <div class="form-field"><label for="p6">Minimum stock</label><input id="p6" name="min_stock" type="number" min="0" required value="<?= e($v['min_stock']) ?>"></div>
    <div class="form-field"><label for="p7">Barcode (optional)</label><input id="p7" name="barcode" value="<?= e($v['barcode']) ?>"></div>
    <div class="form-field"><label for="p8">Icon / emoji</label><input id="p8" name="emoji" value="<?= e($v['emoji']) ?>"></div>
    <div class="form-field img-field">
      <label for="p9">Product photo (JPG, PNG, WebP or GIF, up to 2 MB)</label>
      <?php if ($v['image']): ?><div class="img-current"><?= product_thumb($v, '../') ?><label class="chk"><input type="checkbox" name="remove_image" value="1"> Remove current photo</label></div><?php endif; ?>
      <input id="p9" type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp">
    </div>
    <div class="form-actions"><button class="btn btn-primary"><?= $edit ? 'Save changes' : 'Add product' ?></button><?php if ($edit): ?><a class="btn btn-light" href="products.php">Cancel</a><?php endif; ?></div>
  </form>
</details>

<div class="panel">
  <form class="toolbar" method="get">
    <label class="search-box"><span>⌕</span><input name="q" type="search" value="<?= e($q) ?>" placeholder="Search name, category or barcode"></label>
    <select class="form-control filter-select" name="stock" aria-label="Filter stock status">
      <option value="all"<?= $stock === 'all' ? ' selected' : '' ?>>All stock status</option>
      <option value="in"<?= $stock === 'in' ? ' selected' : '' ?>>In Stock</option>
      <option value="low"<?= $stock === 'low' ? ' selected' : '' ?>>Low Stock</option>
      <option value="out"<?= $stock === 'out' ? ' selected' : '' ?>>Out of Stock</option>
    </select>
    <button class="btn btn-light btn-small">Search</button>
    <span class="result-count"><?= count($list) ?> products</span>
  </form>
  <div class="table-wrap"><table>
    <thead><tr><th>Product</th><th>Category</th><th class="right">Cost</th><th class="right">Price</th><th>Stock</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($list as $p): $s = (int)$p['stock'] <= 0 ? ['Out of stock', 'red'] : ((int)$p['stock'] <= (int)$p['min_stock'] ? ['Low', 'amber'] : ['In stock', 'green']); ?>
      <tr>
        <td class="name-cell"><?= product_thumb($p, '../') ?><span><b><?= e($p['name']) ?></b><div class="muted"><?= e(code('PRD', $p['id'])) ?></div></span></td>
        <td><?= e($p['category']) ?></td>
        <td class="right"><?= peso($p['cost']) ?></td><td class="right amount"><?= peso($p['selling']) ?></td>
        <td><b><?= (int)$p['stock'] ?></b> <span class="muted">/ min <?= (int)$p['min_stock'] ?></span> <span class="soft-badge <?= $s[1] ?>"><?= $s[0] ?></span></td>
        <td><div class="row-actions"><a class="action-btn" href="products.php?edit=<?= (int)$p['id'] ?>">Edit</a><?= act((int)$p['id'], 'delete', 'Delete', 'action-btn danger', 'Delete this product? Past sales keep its name and price.') ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="6" class="no-data">No products found.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<script>
const productPrintData = <?= json_encode($allProducts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function printStockReport(filter) {
  const labels = { all: 'All Stock', in: 'In Stock', low: 'Low Stock', out: 'Out of Stock' };
  const products = productPrintData.filter(p => {
    const stock = Number(p.stock), min = Number(p.min_stock);
    if (filter === 'out') return stock <= 0;
    if (filter === 'low') return stock > 0 && stock <= min;
    if (filter === 'in') return stock > min;
    return true;
  });
  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  const peso = value => '₱' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const rows = products.map(p => {
    const stock = Number(p.stock), min = Number(p.min_stock);
    const status = stock <= 0 ? 'Out of Stock' : (stock <= min ? 'Low Stock' : 'In Stock');
    return '<tr><td>' + escapeHtml('PRD-' + String(p.id).padStart(4, '0')) + '</td><td>' + escapeHtml(p.name) + '</td><td>' + escapeHtml(p.category) + '</td><td class="right">' + peso(p.cost) + '</td><td class="right">' + peso(p.selling) + '</td><td class="right">' + stock + '</td><td>' + escapeHtml(status) + '</td></tr>';
  }).join('');
  const win = window.open('', '_blank', 'width=900,height=750');
  if (!win) {
    alert('Please allow pop-ups to print.');
    return;
  }
  win.document.write('<!doctype html><html><head><meta charset="utf-8"><title>Product Stock Report</title><style>body{font:12px Arial,sans-serif;padding:30px;color:#222}h1{text-align:center;margin:0}p{text-align:center;color:#555}table{width:100%;border-collapse:collapse;margin-top:20px}th,td{padding:8px;border-bottom:1px solid #ddd;text-align:left}th{font-size:10px;text-transform:uppercase}.right{text-align:right}@media print{body{padding:0}}</style></head><body><h1>Carmen Store</h1><p>Product Stock Report — ' + escapeHtml(labels[filter]) + ' — ' + new Date().toLocaleDateString('en-PH') + '<br>' + products.length + ' products</p><table><thead><tr><th>Product ID</th><th>Product</th><th>Category</th><th class="right">Cost</th><th class="right">Price</th><th class="right">Stock</th><th>Status</th></tr></thead><tbody>' + (rows || '<tr><td colspan="7">No products found.</td></tr>') + '</tbody></table></body></html>');
  win.document.close();
  win.focus();
  setTimeout(() => win.print(), 250);
}

document.querySelectorAll('[data-print-stock]').forEach(button => {
  button.addEventListener('click', () => printStockReport(button.dataset.printStock));
});
</script>
<?php admin_foot();
