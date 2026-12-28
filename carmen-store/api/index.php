<?php
require __DIR__ . '/../includes/app.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, int $code = 200) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $m, int $code = 422) { out(['error' => $m], $code); }

function fmt_product(array $r): array {
    return ['id' => code('PRD', $r['id']), 'name' => $r['name'], 'category' => $r['category'],
            'cost' => (float)$r['cost'], 'selling' => (float)$r['selling'], 'stock' => (int)$r['stock'],
            'min' => (int)$r['min_stock'], 'barcode' => $r['barcode'], 'emoji' => $r['emoji'],
            'image' => $r['image'] ? 'uploads/products/' . $r['image'] : null];
}
function fmt_sale(array $r, array $items): array {
    return ['id' => 'CS-' . (1000 + (int)$r['id']), 'date' => date('c', strtotime($r['created_at'])), 'items' => $items,
            'subtotal' => (float)$r['subtotal'], 'discount' => (float)$r['discount'], 'total' => (float)$r['total'],
            'payment' => $r['payment'], 'cashTendered' => (float)$r['cash_tendered'], 'change' => (float)$r['change_given'],
            'customerId' => $r['customer_id'] ? code('CUS', $r['customer_id']) : null,
            'customerName' => $r['customer_name'] ?: 'Walk-in Customer',
            'balance' => (float)$r['balance'], 'cashier' => $r['cashier'] ?: 'Store staff'];
}

function load_data(): array {
    $pdo = db();
    $products = array_map('fmt_product', $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll());
    $customers = array_map(function ($r) {
        return ['id' => code('CUS', $r['id']), 'name' => $r['name'], 'phone' => $r['phone']];
    }, $pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll());
    // Keep a full year available for annual reports, plus older credit sales with balances.
    $rows = $pdo->query("SELECT s.*, u.full_name AS cashier, c.name AS customer_name
        FROM sales s LEFT JOIN users u ON u.id = s.user_id LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.voided_at IS NULL AND (s.created_at >= NOW() - INTERVAL 400 DAY OR (s.payment = 'Credit' AND s.balance > 0))
        ORDER BY s.created_at DESC, s.id DESC")->fetchAll();
    $items = [];
    if ($rows) {
        $ids = implode(',', array_map('intval', array_column($rows, 'id')));
        foreach ($pdo->query("SELECT * FROM sale_items WHERE sale_id IN ($ids) ORDER BY id") as $it) {
            $items[$it['sale_id']][] = ['productId' => $it['product_id'] ? code('PRD', $it['product_id']) : null,
                                         'name' => $it['name'], 'qty' => (int)$it['qty'], 'price' => (float)$it['price']];
        }
    }
    $sales = array_map(function ($r) use ($items) { return fmt_sale($r, $items[$r['id']] ?? []); }, $rows);
    return ['products' => $products, 'customers' => $customers, 'sales' => $sales, 'payments' => []];
}

function api() {
    $u = user();
    if (!$u) fail('Please log in again.', 401);
    $action = $_GET['action'] ?? '';
    $in = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_ok()) fail('Session expired. Refresh the page and try again.', 419);
        $in = json_decode(file_get_contents('php://input'), true);
        if (!is_array($in)) $in = [];
    }
    $pdo = db();

    switch ($action) {
    case 'data':
        out(load_data());

    case 'product_save':
        if ($u['role'] !== 'Administrator') fail('Only administrators can add or edit products.', 403);
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '') fail('Product name is required.');
        $cost = round((float)($in['cost'] ?? 0), 2); $sell = round((float)($in['selling'] ?? 0), 2);
        $stock = (int)($in['stock'] ?? 0); $min = (int)($in['min'] ?? 0);
        if ($cost < 0 || $sell < 0 || $stock < 0 || $min < 0) fail('Prices and stock cannot be negative.');
        $cat = mb_substr(trim((string)($in['category'] ?? '')), 0, 50);
        $emoji = mb_substr(trim((string)($in['emoji'] ?? '')), 0, 16);
        $vals = [mb_substr($name, 0, 120), $cat !== '' ? $cat : 'Other', $cost, $sell, $stock, $min,
                 mb_substr(trim((string)($in['barcode'] ?? '')), 0, 60), $emoji !== '' ? $emoji : '📦'];
        if (!empty($in['id'])) {
            $pdo->prepare('UPDATE products SET name=?, category=?, cost=?, selling=?, stock=?, min_stock=?, barcode=?, emoji=? WHERE id=?')
                ->execute(array_merge($vals, [num_id($in['id'])]));
            out(['ok' => true, 'id' => code('PRD', num_id($in['id']))]);
        }
        $pdo->prepare('INSERT INTO products (name, category, cost, selling, stock, min_stock, barcode, emoji) VALUES (?,?,?,?,?,?,?,?)')
            ->execute($vals);
        out(['ok' => true, 'id' => code('PRD', $pdo->lastInsertId())]);

    case 'product_image':
        if ($u['role'] !== 'Administrator') fail('Only administrators can change product photos.', 403);
        $cur = $pdo->prepare('SELECT image FROM products WHERE id = ?');
        $cur->execute([num_id($_GET['id'] ?? '')]);
        $row = $cur->fetch();
        if (!$row) fail('Product not found.', 404);
        if (empty($_FILES['image'])) fail('Choose an image file.');
        try { $new = save_product_image($_FILES['image'], $row['image']); }
        catch (RuntimeException $ex) { fail($ex->getMessage()); }
        $pdo->prepare('UPDATE products SET image = ? WHERE id = ?')->execute([$new, num_id($_GET['id'])]);
        out(['ok' => true]);

    case 'restock':
        $qty = (int)($in['qty'] ?? 0);
        if ($qty <= 0 || $qty > 100000) fail('Enter a valid whole-number quantity.');
        $st = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
        $st->execute([$qty, num_id($in['id'] ?? '')]);
        if (!$st->rowCount()) fail('Product not found.', 404);
        out(['ok' => true]);

    case 'customer_save':
        $name = trim((string)($in['name'] ?? ''));
        if ($name === '') fail('Customer name is required.');
        $pdo->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)')
            ->execute([mb_substr($name, 0, 100), mb_substr(trim((string)($in['phone'] ?? '')), 0, 40)]);
        out(['ok' => true]);

    case 'sale_create':
        $lines = $in['items'] ?? [];
        if (!is_array($lines) || !$lines) fail('Add at least one product to the cart.');
        $payment = ($in['payment'] ?? '') === 'Credit' ? 'Credit' : 'Cash';
        $qtys = [];
        foreach ($lines as $l) {
            $pn = num_id($l['id'] ?? ''); $q = (int)($l['qty'] ?? 0);
            if ($pn <= 0 || $q <= 0) fail('Invalid cart item.');
            $qtys[$pn] = ($qtys[$pn] ?? 0) + $q;
        }
        $custId = null; $cust = null;
        if ($payment === 'Credit') {
            $custId = num_id($in['customerId'] ?? '');
            $c = $pdo->prepare('SELECT name FROM customers WHERE id = ?');
            $c->execute([$custId]);
            $cust = $c->fetch();
            if (!$cust) fail('Please select a registered customer.');
        }
        $pdo->beginTransaction();
        try {
            ksort($qtys); 
            $sel = $pdo->prepare('SELECT * FROM products WHERE id = ? FOR UPDATE');
            $subtotal = 0; $rows = [];
            foreach ($qtys as $pn => $q) {
                $sel->execute([$pn]);
                $p = $sel->fetch();
                if (!$p) throw new RuntimeException('A product in the cart no longer exists.');
                if ((int)$p['stock'] < $q) throw new RuntimeException('Insufficient stock for ' . $p['name'] . '.');
                $subtotal += (float)$p['selling'] * $q;
                $rows[] = [$p, $q];
            }
            $subtotal = round($subtotal, 2);
            $discount = min(max(0, round((float)($in['discount'] ?? 0), 2)), $subtotal);
            $total = round($subtotal - $discount, 2);
            if ($total <= 0) throw new RuntimeException('Grand total must be greater than zero.');
            $tender = 0.0; $change = 0.0;
            if ($payment === 'Cash') {
                $tender = round((float)($in['cashTendered'] ?? 0), 2);
                if ($tender < $total) throw new RuntimeException('Cash tendered is less than the grand total.');
                $change = round($tender - $total, 2);
            }
            $pdo->prepare('INSERT INTO sales (user_id, customer_id, payment, subtotal, discount, total, cash_tendered, change_given, balance) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$u['id'], $custId, $payment, $subtotal, $discount, $total, $tender, $change, $payment === 'Credit' ? $total : 0]);
            $sid = (int)$pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, name, qty, price) VALUES (?,?,?,?,?)');
            $upd = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
            $outItems = [];
            foreach ($rows as $pair) {
                $p = $pair[0]; $q = $pair[1];
                $ins->execute([$sid, $p['id'], $p['name'], $q, $p['selling']]);
                $upd->execute([$q, $p['id']]);
                $outItems[] = ['productId' => code('PRD', $p['id']), 'name' => $p['name'], 'qty' => $q, 'price' => (float)$p['selling']];
            }
            $pdo->commit();
        } catch (RuntimeException $ex) {
            $pdo->rollBack(); fail($ex->getMessage());
        } catch (Throwable $ex) {
            $pdo->rollBack(); throw $ex;
        }
        out(['id' => 'CS-' . (1000 + $sid), 'date' => date('c'), 'items' => $outItems, 'subtotal' => $subtotal,
             'discount' => $discount, 'total' => $total, 'payment' => $payment, 'cashTendered' => $tender, 'change' => $change,
             'customerId' => $custId ? code('CUS', $custId) : null, 'customerName' => $cust['name'] ?? 'Walk-in Customer',
             'balance' => $payment === 'Credit' ? $total : 0, 'cashier' => $u['full_name']]);

    case 'payment_create':
        $custId = num_id($in['customerId'] ?? '');
        $amount = round((float)($in['amount'] ?? 0), 2);
        if ($amount <= 0) fail('Enter a payment amount above zero.');
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare("SELECT id, balance FROM sales WHERE customer_id = ? AND payment = 'Credit' AND voided_at IS NULL AND balance > 0 ORDER BY created_at, id FOR UPDATE");
            $q->execute([$custId]);
            $debts = $q->fetchAll();
            $owed = round((float)array_sum(array_column($debts, 'balance')), 2);
            if ($amount > $owed) throw new RuntimeException('Enter a valid amount up to ' . peso($owed) . '.');
            $left = $amount;
            $up = $pdo->prepare('UPDATE sales SET balance = ? WHERE id = ?');
            foreach ($debts as $d) {
                if ($left <= 0) break;
                $paid = min((float)$d['balance'], $left);
                $up->execute([round((float)$d['balance'] - $paid, 2), $d['id']]);
                $left = round($left - $paid, 2);
            }
            $pdo->prepare('INSERT INTO payments (customer_id, user_id, amount) VALUES (?,?,?)')->execute([$custId, $u['id'], $amount]);
            $pdo->commit();
        } catch (RuntimeException $ex) {
            $pdo->rollBack(); fail($ex->getMessage());
        } catch (Throwable $ex) {
            $pdo->rollBack(); throw $ex;
        }
        out(['ok' => true]);

    case 'profile_save':
        $name = trim((string)($in['fullName'] ?? '')); $email = trim((string)($in['email'] ?? '')); $pw = (string)($in['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter your name and a valid email address.');
        if ($pw !== '') {
            if (strlen($pw) < 6) fail('Password must be at least 6 characters.');
            if ($pw !== (string)($in['confirm'] ?? '')) fail('New passwords do not match.');
        }
        $d = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $d->execute([$email, $u['id']]);
        if ($d->fetch()) fail('That email is already being used.');
        if ($pw !== '') {
            $pdo->prepare('UPDATE users SET full_name=?, email=?, password_hash=? WHERE id=?')->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        } else {
            $pdo->prepare('UPDATE users SET full_name=?, email=? WHERE id=?')->execute([$name, $email, $u['id']]);
        }
        $u['full_name'] = $name; $u['email'] = $email;
        out(['user' => js_user($u)]);

    default:
        fail('Unknown action.', 404);
    }
}

try {
    api();
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    out(['error' => 'Database error. Check that MySQL is running and schema.sql is imported.'], 500);
}
