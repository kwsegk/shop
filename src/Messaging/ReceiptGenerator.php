<?php
declare(strict_types=1);

namespace App\Messaging;

use App\Database\PdoTransactionManager;
use Closure;
use DomainException;
use PDO;

final class ReceiptGenerator
{
    /** @param Closure(): PDO $connect */
    public function __construct(private readonly Closure $connect) {}

    public function generate(ReceiptTask $task): bool
    {
        $db = ($this->connect)();
        $db->exec('SET SESSION innodb_lock_wait_timeout = 5');

        return (new PdoTransactionManager($db))->transactional(function () use ($db, $task): bool {
            $statement = $db->prepare('SELECT total_amount, currency, created_at FROM orders WHERE id = ? FOR UPDATE');
            $statement->execute([$task->orderId]);
            $order = $statement->fetch(PDO::FETCH_ASSOC);
            if ($order === false) {
                throw new DomainException('order_not_found');
            }

            $statement = $db->prepare('SELECT 1 FROM order_receipts WHERE order_id = ?');
            $statement->execute([$task->orderId]);
            if ($statement->fetchColumn() !== false) {
                return false;
            }

            $statement = $db->prepare('SELECT sku, qty, price_amount FROM order_items WHERE order_id = ? ORDER BY product_id');
            $statement->execute([$task->orderId]);
            $items = $statement->fetchAll(PDO::FETCH_ASSOC);
            if ($items === []) {
                throw new DomainException('order_has_no_items');
            }

            $subtotal = 0;
            foreach ($items as &$item) {
                $item['qty'] = (int) $item['qty'];
                $item['price_amount'] = (int) $item['price_amount'];
                $item['line_total_amount'] = $item['qty'] * $item['price_amount'];
                $subtotal += $item['line_total_amount'];
            }
            unset($item);

            $document = json_encode([
                'orderId' => $task->orderId,
                'orderedAt' => $order['created_at'],
                'currency' => $order['currency'],
                'items' => $items,
                'subtotalAmount' => $subtotal,
                'discountAmount' => $subtotal - (int) $order['total_amount'],
                'totalAmount' => (int) $order['total_amount'],
            ], JSON_THROW_ON_ERROR);

            $db->prepare('INSERT INTO order_receipts (order_id, message_id, document) VALUES (?, ?, ?)')
                ->execute([$task->orderId, $task->messageId, $document]);
            return true;
        });
    }
}
