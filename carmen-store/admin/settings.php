<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$fields = ['store_name' => 'Store name', 'tagline' => 'Tagline (shown on the front page)', 'address' => 'Address', 'phone' => 'Phone number', 'hours' => 'Opening hours'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $st = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($fields as $k => $label) $st->execute([$k, mb_substr(trim($_POST[$k] ?? ''), 0, 255)]);
    flash('Store settings saved. The front page is updated.');
    redirect('settings.php');
}
admin_head($me, 'Store settings', 'settings');
?>
<div class="page-intro"><div><h1>Store settings</h1><p>These details appear on the public front page.</p></div><a class="btn btn-light" href="../index.php" target="_blank" rel="noopener">View front page</a></div>
<div class="panel narrow">
  <form method="post" class="admin-form single">
    <?= csrf_field() ?>
    <?php foreach ($fields as $k => $label): ?>
      <div class="form-field"><label for="s_<?= $k ?>"><?= e($label) ?></label><input id="s_<?= $k ?>" name="<?= $k ?>" value="<?= e(setting($k)) ?>"<?= $k === 'store_name' ? ' required' : '' ?>></div>
    <?php endforeach; ?>
    <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
  </form>
</div>
<?php admin_foot();
