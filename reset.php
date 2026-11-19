<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/db.php';
foreach (['schema.sql', 'seed.sql'] as $file) {
    $content = file_get_contents(__DIR__ . "/sql/$file");
    foreach (array_filter(array_map('trim', explode(';', $content))) as $sql) {
        $pdo->exec($sql);
    }
}
echo "База пересоздана\n";