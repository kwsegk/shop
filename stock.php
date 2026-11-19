<?php
return function (PDO $pdo): void {
    $s = $pdo->query("SELECT sku, stock FROM products WHERE sku IN ('MUG-01','TEE-01')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $orders = $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    echo "  склад: кружек {$s['MUG-01']}, футболок {$s['TEE-01']}; заказов в базе: $orders\n";
};