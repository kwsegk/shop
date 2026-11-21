<?php
declare(strict_types=1);

namespace App\Repository\PdoRepository;

use App\Cart\Cart;
use App\Repository\OrderRepository;
use PDO;
use RuntimeException;

final class PdoOrderRepository implements OrderRepository
{
    public function __construct(private PDO $pdo) {}

    public function add(Cart $cart): int
    {
        $total = $cart->total();
        $this->pdo->prepare('INSERT INTO orders (total_amount, currency) VALUES (?, ?)')
            ->execute([$total->amount, $total->currency->value]);
        $orderId = (int) $this->pdo->lastInsertId();

        $stmt = $this->pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, sku, qty, price_amount)
     SELECT ?, id, sku, ?, ?
     FROM products
     WHERE sku = ?'
        );
        foreach ($cart as $sku => $item) {
            $stmt->execute([$orderId, $item->qty, $item->unitPrice->amount, $sku]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException("Позиция $sku не сохранена");
            }
        }
        return $orderId;
    }
}
