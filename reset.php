<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Сброс базы разрешён только из командной строки.\n");
}

$pdo = require __DIR__ . '/db.php';

$tablesToDrop = [
    'order_items',
    'orders',
    'products',
    'categories',
    'users',
];

$sqlFiles = [
    'schema.sql',
    'seed.sql',
    'add_categories.sql',
    'add_users.sql',
];

function runSqlFile(PDO $pdo, string $path): void
{
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException("Не удалось прочитать файл: $path");
    }

    foreach (explode(';', $content) as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
}

try {
    foreach ($sqlFiles as $file) {
        $path = __DIR__ . '/sql/' . $file;
        if (!is_readable($path)) {
            throw new RuntimeException("SQL-файл недоступен: $path");
        }
    }

    echo "Сбрасываем учебную базу...\n";

    foreach ($tablesToDrop as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
        echo "Удалена (если существовала): $table\n";
    }

    foreach ($sqlFiles as $file) {
        runSqlFile($pdo, __DIR__ . '/sql/' . $file);
        echo "Выполнен: $file\n";
    }

    echo "\nГотово! Таблицы products, orders, order_items, categories и users созданы заново.\n";
    echo "Тестовые товары и категории добавлены; таблица users пока пустая.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Ошибка сброса базы: {$e->getMessage()}\n");
    fwrite(STDERR, "Внимание: MySQL DDL не откатывается обычным rollback; база может быть частично пересоздана.\n");
    exit(1);
}
