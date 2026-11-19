<?php
declare(strict_types=1);

namespace App\Models;

use Phalcon\Mvc\Model;

class OrderItemRecord extends Model
{
    public int $order_id;
    public int $product_id;
    public string $sku;
    public int $qty;
    public int $price_amount;

    public function initialize(): void
    {
        $this->setSource('order_items');
        $this->setConnectionService('ormDb');

        $this->belongsTo(
            'order_id',
            OrderRecord::class,
            'id',
            ['alias' => 'Order']
        );

        $this->belongsTo(
            'product_id',
            ProductRecord::class,
            'id',
            ['alias' => 'Product']
        );
    }
}