<?php
require __DIR__ . '/_layout.php';
$me = require_admin();
$pdo = db();

function sql_dump(PDO $pdo): string {
    $dump = "-- Carmen Store backup\n";
    $dump .= "-- Generated " . date('Y-m-d H:i:s') . "\n";
    $dump .= "SET FOREIGN_KEY_CHECKS=0;\n";
    $dump .= "SET NAMES utf8mb4;\n\n";

    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $safeTable = '`' . str_replace('`', '``', (string)$table) . '`';
        $create = $pdo->query('SHOW CREATE TABLE ' . $safeTable)->fetch();
        $dump .= "DROP TABLE IF EXISTS " . $safeTable . ";\n";
        $dump .= rtrim($create['Create Table'] ?? '') . ";\n\n";

        $rows = $pdo->query('SELECT * FROM ' . $safeTable)->fetchAll();
        if (!$rows) continue;
        $columns = array_keys($rows[0]);
        $quotedColumns = array_map(function ($column) {
            return '`' . str_replace('`', '``', (string)$column) . '`';
        }, $columns);

        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row[$column];
                $values[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
            }
            $dump .= 'INSERT INTO ' . $safeTable . ' (' . implode(', ', $quotedColumns) . ") VALUES (" . implode(', ', $values) . ");\n";
        }
        $dump .= "\n";
    }
    $dump .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $dump;
}

function add_directory_to_zip(ZipArchive $zip, string $directory): void {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(dirname($directory)) + 1));
            $zip->addFile($file->getPathname(), $relative);
        }
    }
}

function split_sql_statements(string $sql): iterable {
    $statement = '';
    $quote = '';
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';

        if ($quote !== '') {
            $statement .= $char;
            if ($char === '\\' && $quote !== '`' && $next !== '') {
                $statement .= $next;
                $i++;
            } elseif ($char === $quote) {
                if ($next === $quote) {
                    $statement .= $next;
                    $i++;
                } else {
                    $quote = '';
                }
            }
            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $statement .= $char;
        } elseif ($char === '#' || ($char === '-' && $next === '-' && ($i + 2 >= $length || ord($sql[$i + 2]) <= 32))) {
            while ($i < $length && $sql[$i] !== "\n") $i++;
            $statement .= "\n";
        } elseif ($char === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) throw new RuntimeException('The backup contains an incomplete SQL comment.');
            $statement .= ' ';
            $i = $end + 1;
        } elseif ($char === ';') {
            if (trim($statement) !== '') yield trim($statement);
            $statement = '';
        } else {
            $statement .= $char;
        }
    }

    if ($quote !== '') throw new RuntimeException('The backup contains an incomplete SQL string.');
    if (trim($statement) !== '') yield trim($statement);
}

function restore_sql(PDO $pdo, string $sql): void {
    if (strpos($sql, '-- Carmen Store backup') !== 0) {
        throw new RuntimeException('This does not look like a Carmen Store backup.');
    }
    $allowedTables = ['users', 'products', 'customers', 'sales', 'sale_items', 'payments', 'settings'];
    $createdTables = [];
    $hasStatements = false;
    foreach (split_sql_statements($sql) as $statement) {
        $hasStatements = true;
        if (preg_match('/^SET\s+FOREIGN_KEY_CHECKS\s*=\s*[01]$/i', $statement)
            || preg_match('/^SET\s+NAMES\s+utf8mb4$/i', $statement)) continue;

        if (preg_match('/^(?:DROP TABLE IF EXISTS|CREATE TABLE)\s+`([a-zA-Z0-9_]+)`(?:\s|$)/i', $statement, $match)
            || preg_match('/^INSERT INTO\s+`([a-zA-Z0-9_]+)`\s*\(/i', $statement, $match)) {
            if (!in_array($match[1], $allowedTables, true)) {
                throw new RuntimeException('The backup contains an unsupported table.');
            }
            if (stripos($statement, 'CREATE TABLE') === 0 && !preg_match('/^CREATE TABLE\s+`[a-zA-Z0-9_]+`\s*\(/i', $statement)) {
                throw new RuntimeException('The backup contains an invalid table definition.');
            }
            if (stripos($statement, 'CREATE TABLE') === 0) $createdTables[] = $match[1];
            if (stripos($statement, 'INSERT INTO') === 0 && !preg_match('/^INSERT INTO\s+`[a-zA-Z0-9_]+`\s+\(`[a-zA-Z0-9_]+`(?:, `?[a-zA-Z0-9_]+`?)*\)\s+VALUES\s+\((?:NULL|\'(?:\\\\.|\'\'|[^\'])*\')(?:, (?:NULL|\'(?:\\\\.|\'\'|[^\'])*\'))*\)$/is', $statement)) {
                throw new RuntimeException('The backup contains an invalid data row.');
            }
            continue;
        }
        throw new RuntimeException('The backup contains an unsupported SQL command.');
    }

    if (!$hasStatements) throw new RuntimeException('The backup file is empty.');
    if (array_diff($allowedTables, $createdTables)) throw new RuntimeException('The backup is missing one or more required tables.');
    foreach (split_sql_statements($sql) as $statement) $pdo->exec($statement);
}

function stage_backup_zip(string $path, string $stageDir): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('ZIP support is unavailable. Upload a .sql backup instead.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('The ZIP backup could not be opened.');

    $sql = null;
    $images = [];
    $totalSize = 0;
    try {
        if ($zip->numFiles > 5000) throw new RuntimeException('The ZIP backup contains too many files.');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || strpos($name, '\\') !== false || strpos($name, '/') === 0) {
                throw new RuntimeException('The ZIP backup contains an invalid file path.');
            }
            $parts = explode('/', rtrim($name, '/'));
            foreach ($parts as $part) {
                if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('The ZIP backup contains an invalid file path.');
            }

            $stat = $zip->statIndex($i);
            $totalSize += (int)($stat['size'] ?? 0);
            if ($totalSize > 536870912) throw new RuntimeException('The expanded ZIP backup is too large.');

            if ($name === 'database.sql') {
                if ($sql !== null) throw new RuntimeException('The ZIP backup contains more than one database dump.');
                if ((int)($stat['size'] ?? 0) > 104857600) throw new RuntimeException('The database dump is too large.');
                $sql = $zip->getFromIndex($i);
                if (!is_string($sql)) throw new RuntimeException('The database dump could not be read from the ZIP backup.');
                continue;
            }

            if (preg_match('#^uploads/products/([a-f0-9]+\.(?:jpg|png|gif|webp))$#i', $name, $match)) {
                $staged = $stageDir . DIRECTORY_SEPARATOR . $match[1];
                $input = $zip->getStream($name);
                $output = fopen($staged, 'wb');
                if (!$input || !$output) throw new RuntimeException('A product image could not be staged.');
                $copied = stream_copy_to_stream($input, $output);
                fclose($input);
                fclose($output);
                if ($copied === false || $copied !== (int)($stat['size'] ?? 0)) throw new RuntimeException('A product image could not be fully staged.');
                $images[] = [$staged, $match[1]];
            }
        }
    } finally {
        $zip->close();
    }
    if ($sql === null) throw new RuntimeException('The ZIP backup does not contain database.sql.');
    return [$sql, $images];
}

function remove_product_images(): array {
    $directory = __DIR__ . '/../uploads/products';
    if (!is_dir($directory)) return [];

    $entries = scandir($directory);
    if ($entries === false) return ['The product image folder could not be read.'];

    $errors = [];
    foreach ($entries as $entry) {
        if (!preg_match('/^[a-f0-9]{20}\.(?:jpg|png|gif|webp)$/i', $entry)) continue;
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_file($path) && !unlink($path)) $errors[] = $entry;
    }
    return $errors;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['do'] ?? '';
    if ($action === 'reset_all') {
        if (($_POST['confirm_reset_backup'] ?? '') !== '1' || ($_POST['confirm_reset_text'] ?? '') !== 'RESET ALL') {
            flash('Confirm that you have downloaded a backup and enter RESET ALL before continuing.', 'err');
            redirect('backup.php');
        }

        try {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM payments');
            $pdo->exec('DELETE FROM sale_items');
            $pdo->exec('DELETE FROM sales');
            $pdo->exec('DELETE FROM customers');
            $pdo->exec('DELETE FROM products');
            $stmt = $pdo->prepare('DELETE FROM users WHERE id <> ?');
            $stmt->execute([(int)$me['id']]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Reset failed: ' . $error->getMessage(), 'err');
            redirect('backup.php');
        }

        $imageErrors = remove_product_images();
        if ($imageErrors) {
            flash('Store data was reset, but some product images could not be removed: ' . implode(', ', $imageErrors), 'err');
        } else {
            flash('Store data reset successfully. Your administrator account and store settings were kept.');
        }
        redirect('backup.php');
    }
    if ($action === 'restore_backup') {
        if (($_POST['confirm_restore'] ?? '') !== '1') {
            flash('Confirm that you understand this will replace the current database.', 'err');
            redirect('backup.php');
        }
        $file = $_FILES['backup_file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            flash('Choose a valid backup file to restore.', 'err');
            redirect('backup.php');
        }
        if ((int)$file['size'] < 1 || (int)$file['size'] > 104857600) {
            flash('The backup file must be smaller than 100 MB.', 'err');
            redirect('backup.php');
        }

        $stageDir = tempnam(sys_get_temp_dir(), 'carmen_restore_');
        if ($stageDir === false || !unlink($stageDir) || !mkdir($stageDir, 0700)) {
            flash('A temporary restore folder could not be created.', 'err');
            redirect('backup.php');
        }
        try {
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($extension === 'zip') {
                list($sql, $images) = stage_backup_zip($file['tmp_name'], $stageDir);
            } elseif ($extension === 'sql') {
                $sql = file_get_contents($file['tmp_name']);
                if (!is_string($sql)) throw new RuntimeException('The SQL backup could not be read.');
                $images = [];
            } else {
                throw new RuntimeException('Choose a .sql or .zip backup file.');
            }
            restore_sql($pdo, $sql);

            $imageDir = __DIR__ . '/../uploads/products';
            if ($images && !is_dir($imageDir) && !mkdir($imageDir, 0755, true)) {
                throw new RuntimeException('The database was restored, but the product image folder could not be created.');
            }
            foreach ($images as $image) {
                if (!copy($image[0], $imageDir . '/' . $image[1])) {
                    throw new RuntimeException('The database was restored, but a product image could not be copied.');
                }
            }
            flash('Backup restored successfully.');
        } catch (Throwable $error) {
            flash('Restore failed: ' . $error->getMessage(), 'err');
        } finally {
            foreach (glob($stageDir . DIRECTORY_SEPARATOR . '*') ?: [] as $stagedFile) @unlink($stagedFile);
            @rmdir($stageDir);
        }
        redirect('backup.php');
    }
    if ($action !== 'download_backup') redirect('backup.php');

    $sql = sql_dump($pdo);
    $stamp = date('Y-m-d_His');

    if (class_exists('ZipArchive')) {
        $temp = tempnam(sys_get_temp_dir(), 'carmen_backup_');
        $zip = new ZipArchive();
        if ($zip->open($temp, ZipArchive::OVERWRITE) === true) {
            $zip->addFromString('database.sql', $sql);
            $uploads = __DIR__ . '/../uploads';
            if (is_dir($uploads)) add_directory_to_zip($zip, $uploads);
            $zip->close();

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="carmen-store-backup-' . $stamp . '.zip"');
            header('Content-Length: ' . filesize($temp));
            readfile($temp);
            @unlink($temp);
            exit;
        }
        @unlink($temp);
    }

    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="carmen-store-backup-' . $stamp . '.sql"');
    header('Content-Length: ' . strlen($sql));
    echo $sql;
    exit;
}

admin_head($me, 'Backup', 'backup');
?>
<div class="page-intro"><div><h1>Backup</h1><p>Download or restore a copy of the store database, or reset store data.</p></div></div>
<div class="panel narrow">
  <div class="admin-form single">
    <div>
      <h2 style="margin:0 0 8px">Create a backup</h2>
      <p class="muted" style="margin:0 0 16px">Includes all database tables and, when ZIP support is available, product images from the uploads folder.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="download_backup">
        <button class="btn btn-primary" type="submit">↓ Download backup</button>
      </form>
    </div>
  </div>
</div>
<div class="panel narrow" style="margin-top:17px">
  <div class="admin-form single">
    <div>
      <h2 style="margin:0 0 8px">Restore a backup</h2>
      <p class="muted" style="margin:0 0 16px">Restoring replaces the current database. ZIP backups also restore product images. Keep a separate copy of your current data before continuing.</p>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="restore_backup">
        <div class="form-field"><label for="backup-file">Backup file (.sql or .zip, up to 100 MB)</label><input id="backup-file" name="backup_file" type="file" accept=".sql,.zip" required></div>
        <label class="chk" style="margin:14px 0"><input type="checkbox" name="confirm_restore" value="1" required> I understand this will replace the current database.</label>
        <button class="btn btn-danger" type="submit" onclick="return confirm('This will replace the current database. Continue?')">Restore backup</button>
      </form>
    </div>
  </div>
</div>
<div class="panel narrow" style="margin-top:17px">
  <div class="admin-form single">
    <div>
      <h2 style="margin:0 0 8px">Reset all store data</h2>
      <p class="muted" style="margin:0 0 16px">Permanently clears sales, sale items, payments, customers, products, other staff accounts, and product images. Your current administrator account and store settings will be kept. Download a backup first; this cannot be undone.</p>
      <form method="post" onsubmit="return confirm('This permanently clears all store data except your administrator account and settings. Continue?')">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="reset_all">
        <label class="chk" style="margin:14px 0"><input type="checkbox" name="confirm_reset_backup" value="1" required> I have downloaded a backup and understand this cannot be undone.</label>
        <div class="form-field" style="max-width:320px;margin-bottom:14px"><label for="confirm-reset-text">Type RESET ALL to confirm</label><input id="confirm-reset-text" name="confirm_reset_text" required autocomplete="off"></div>
        <button class="btn btn-danger" type="submit">Reset all store data</button>
      </form>
    </div>
  </div>
</div>
<?php admin_foot();
