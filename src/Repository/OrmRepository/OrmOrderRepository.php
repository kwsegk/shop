<?php
declare(strict_types=1);

namespace App\Repository\OrmRepository;

use App\Models\OrderItemRecord;
use App\Models\OrderRecord;
use App\Models\ProductRecord;
use App\Repository\OrderRepository;

use App\Cart\Cart;
use RuntimeException;

class OrmOrderRepository implements OrderRepository
{
    public function add(Cart $cart): int
    {
        $total = $cart->total();
        $order = new OrderRecord();
        $order->total_amount = $total->amount;
        $order->currency = $total->currency->value;

        if (!$order->save()) {
            throw new RuntimeException('Order not saved');
        }

        foreach ($cart as $sku => $item)
        {
            $productRecord = ProductRecord::findFirst([
                'conditions' => 'sku = :sku:',
                'bind' => [
                    'sku' => $sku
                ]
            ]);

            if (empty($productRecord)) {
                throw new RuntimeException('Товар не найден');
            }

            $orderItem = new OrderItemRecord();
            $orderItem->order_id = $order->id;
            $orderItem->product_id = $productRecord->id;
            $orderItem->sku = $sku;
            $orderItem->qty = $item->qty;
            $orderItem->price_amount = $item->product->prict()->amount;

            if (!$orderItem->save()) {
                throw new RuntimeException('Заказ не был сохранеён');
            }
        }

        return (int) $order->id;
    }

}