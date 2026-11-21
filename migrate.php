<?php
declare(strict_types=1);

use App\Database\SchemaMigrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require __DIR__ . '/vendor/autoload.php';

try {
    $schema = new SchemaMigrator(require __DIR__ . '/db.php');
    $schema->migrate();
    if (in_array('--seed', $argv, true)) {
        $schema->seedDemoData();
    }
    echo "Миграции выполнены.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
