<?php
declare(strict_types=1);

namespace App\Repository;

use App\Domain\Product;

interface ProductRepository
{
    public function findBySku(string $sku): ?Product;

    public function findBySkuForUpdate(string $sku): ?Product;

    public function save(Product $product): void;

    public function updatePrice(Product $product): void;

    public function updateStock(Product $product): void;
}
