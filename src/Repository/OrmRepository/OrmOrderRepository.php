<?php
declare(strict_types=1);

namespace App\Repository\OrmRepository;

use App\Models\OrderItemRecord;
use App\Models\OrderRecord;
use App\Models\ProductRecord;
use App\Repository\OrderRepository;

use App\Cart\Cart;
use Phalcon\Mvc\Model\ManagerInterface;
use RuntimeException;

class OrmOrderRepository implements OrderRepository
{
    public function __construct(private ManagerInterface $models) {}

    public function add(Cart $cart): int
    {
        $total = $cart->total();
        $order = new OrderRecord();
        $order->total_amount = $total->amount;
        $order->currency = $total->currency->value;

        if (!$order->save()) {
            throw new RuntimeException('Order not saved');
        }

        $bind = [];
        $placeholders = [];
        foreach ($cart as $sku => $item) {
            $key = 'sku' . count($bind);
            $bind[$key] = $sku;
            $placeholders[] = ':' . $key . ':';
        }

        $rows = $this->models->executeQuery(
            'SELECT id, sku FROM [' . ProductRecord::class . '] WHERE sku IN (' . implode(', ', $placeholders) . ')',
            $bind
        );
        $productIds = [];
        foreach ($rows as $row) {
            $productIds[$row->sku] = (int) $row->id;
        }

        foreach ($cart as $sku => $item) {
            $orderItem = new OrderItemRecord();
            $orderItem->order_id = $order->id;
            $orderItem->product_id = $productIds[$sku] ?? throw new RuntimeException('Товар не найден');
            $orderItem->sku = $sku;
            $orderItem->qty = $item->qty;
            $orderItem->price_amount = $item->unitPrice->amount;

            if (!$orderItem->save()) {
                throw new RuntimeException('Позиция заказа не сохранена');
            }
        }

        return (int) $order->id;
    }

}
