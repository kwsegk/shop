<?php
declare(strict_types=1);

namespace App\Models;

use Phalcon\Mvc\Model;

class OrderRecord extends Model
{
    public ?int $id = null;
    public int $total_amount;
    public string $currency;
    public ?string $created_at = null;

    public function initialize()
    {
        $this->setSource('orders');
        $this->setConnectionService('ormDb');
        $this->skipAttributesOnCreate(['created_at']);

        $this->hasMany(
            'id',
            OrderItemRecord::class,
            'order_id',
            ['alias' => 'Items']
        );
    }
}
