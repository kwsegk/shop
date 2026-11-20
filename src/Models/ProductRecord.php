<?php
declare(strict_types=1);

namespace App\Models;

use Phalcon\Mvc\Model;

class ProductRecord extends Model
{
    public ?int $id = null;
    public string $sku;
    public string $name;
    public int $price_amount;
    public string $currency;
    public int $stock;
    public string $status;
    public ?int $category_id = null;

    public function initialize(): void
    {
        $this->setSource('products');
        $this->setConnectionService('ormDb');

        $this->belongsTo(
            'category_id',
            CategoryRecord::class,
            'id',
            ['alias' => 'Category']
        );
    }
}
