<?php
declare(strict_types=1);

use App\Database\SchemaMigrator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Сброс базы разрешён только из командной строки.\n");
}

require __DIR__ . '/vendor/autoload.php';

$tablesToDrop = [
    // У старых учебных баз эти таблицы ссылаются на orders.
    'order_receipts',
    'order_outbox',
    'order_items',
    'orders',
    'products',
    'categories',
    'users',
    'login_attempts',
];

try {
    $pdo = require __DIR__ . '/db.php';

    echo "Сбрасываем учебную базу...\n";

    foreach ($tablesToDrop as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
        echo "Удалена (если существовала): $table\n";
    }

    $schema = new SchemaMigrator($pdo);
    $schema->migrate();
    $schema->seedDemoData();

    echo "\nГотово! Таблицы созданы заново.\n";
    echo "Тестовые товары и категории добавлены; таблица users пока пустая.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Ошибка сброса базы: {$e->getMessage()}\n");
    fwrite(STDERR, "Внимание: MySQL DDL не откатывается обычным rollback; база может быть частично пересоздана.\n");
    exit(1);
}
