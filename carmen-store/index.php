<?php
require __DIR__ . '/includes/app.php';

$products = []; $dbOk = true; $me = null;
try {
    $products = db()->query('SELECT name, category, selling, stock, min_stock, emoji, image FROM products ORDER BY category, name')->fetchAll();
    $me = user();
} catch (Throwable $t) { $dbOk = false; }

$store = setting('store_name', 'Carmen Store');
$tagline = setting('tagline', 'Your neighborhood store for everyday needs.');
$address = setting('address'); $phone = setting('phone'); $hours = setting('hours');
$groups = [];
foreach ($products as $p) $groups[$p['category']][] = $p;
$board = array_slice(array_values(array_filter($products, function ($p) { return (int)$p['stock'] > 0; })), 0, 8);

function stock_note(array $p): string {
    if ((int)$p['stock'] <= 0) return 'Sold out';
    if ((int)$p['stock'] <= (int)$p['min_stock']) return 'Few left';
    return '';
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="theme-color" content="#243b63">
  <title><?= e($store) ?> · Prices and store hours</title>
  <meta name="description" content="<?= e($tagline) ?> Check today's prices and what's in stock.">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=DM+Sans:wght@400;500;700&display=swap">
  <link rel="stylesheet" href="css/landing.css">
</head>
<body>
<header class="site-nav">
  <a class="logo" href="index.php"><img class="logo-mark" src="assets/store-logo.png" alt=""><?= e($store) ?></a>
  <nav aria-label="Main">
    <a href="#shelf">Full list</a>
    <a href="#visit">Visit us</a>
    <?php if ($me): ?>
      <a class="nav-cta" href="<?= $me['role'] === 'Administrator' ? 'admin/' : 'store.php' ?>"><?= $me['role'] === 'Administrator' ? 'Open admin' : 'Open the store system' ?></a>
    <?php else: ?>
      <a class="nav-cta" href="login.php">Staff login</a>
    <?php endif; ?>
  </nav>
</header>

<main>
  <section class="hero">
    <div class="hero-copy">
      <h1>Check the shelf before you walk over.</h1>
      <p><?= e($tagline) ?> Prices and stock below come straight from the store's own inventory, so what you see is what's on the counter.</p>
      <div class="hero-actions">
        <a class="btn solid" href="#shelf">Browse the full list</a>
        <a class="btn line" href="#visit">Hours and address</a>
      </div>
    </div>

    <aside class="board" aria-labelledby="board-title">
      <div class="board-head"><h2 id="board-title">Today's prices</h2><span>Live from inventory</span></div>
      <?php if (!$dbOk): ?>
        <p class="board-empty">Prices will show here once the database is connected. See README.md for setup.</p>
      <?php elseif (!$board): ?>
        <p class="board-empty">No products are listed yet. Add some in the admin panel.</p>
      <?php else: ?>
        <ul class="board-list">
          <?php foreach ($board as $p): $n = stock_note($p); ?>
            <li>
              <span class="b-name"><?= product_thumb($p) ?> <?= e($p['name']) ?><?php if ($n): ?> <em><?= e($n) ?></em><?php endif; ?></span>
              <span class="b-dots" aria-hidden="true"></span>
              <span class="b-price"><?= peso($p['selling']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </aside>
  </section>

  <section class="shelf" id="shelf">
    <div class="section-head">
      <h2>Everything on the shelf</h2>
      <label class="finder"><span class="sr">Search products</span><input id="finder" type="search" placeholder="Search, e.g. rice or soap" autocomplete="off"></label>
    </div>
    <?php if ($groups): ?>
      <div class="groups" id="groups">
        <?php foreach ($groups as $cat => $list): ?>
          <section class="group">
            <h3><?= e($cat) ?></h3>
            <ul>
              <?php foreach ($list as $p): $n = stock_note($p); ?>
                <li class="<?= (int)$p['stock'] <= 0 ? 'out' : '' ?>" data-name="<?= e(strtolower($p['name'] . ' ' . $cat)) ?>">
                  <span><?= product_thumb($p) ?> <?= e($p['name']) ?><?php if ($n): ?> <em><?= e($n) ?></em><?php endif; ?></span>
                  <b><?= peso($p['selling']) ?></b>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endforeach; ?>
      </div>
      <p class="none hidden" id="none">Nothing matches that search. Try a shorter word.</p>
    <?php else: ?>
      <p class="none">The product list is empty for now.</p>
    <?php endif; ?>
  </section>

  <section class="visit" id="visit">
    <h2>Visit us</h2>
    <dl>
      <div><dt>Open</dt><dd><?= e($hours ?: 'Ask the store for hours') ?></dd></div>
      <div><dt>Find us</dt><dd><?= e($address ?: 'Address coming soon') ?></dd></div>
      <?php if ($phone): ?><div><dt>Call</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a></dd></div><?php endif; ?>
      <div><dt>Pay with</dt><dd>Cash or store credit</dd></div>
    </dl>
  </section>
</main>

<footer class="site-foot">
  <span>© <?= date('Y') ?> <?= e($store) ?></span>
  <a href="login.php">Staff login</a>
</footer>

<script>
(function () {
  var input = document.getElementById('finder');
  if (!input) return;
  var rows = document.querySelectorAll('#groups li'), groups = document.querySelectorAll('#groups .group'), none = document.getElementById('none');
  input.addEventListener('input', function () {
    var q = input.value.trim().toLowerCase(), shown = 0;
    rows.forEach(function (li) { var hit = !q || li.dataset.name.indexOf(q) !== -1; li.hidden = !hit; if (hit) shown++; });
    groups.forEach(function (g) { g.hidden = !g.querySelector('li:not([hidden])'); });
    none.classList.toggle('hidden', shown > 0);
  });
})();
</script>
</body>
</html>
