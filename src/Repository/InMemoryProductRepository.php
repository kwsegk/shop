<?php
declare(strict_types=1);

namespace App\Repository;

use App\Domain\Product;

final class InMemoryProductRepository implements ProductRepository
{
    private array $items = [];

    public function findBySku(string $sku): ?Product
    {
        return $this->items[$sku] ?? null;
    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        return $this->findBySku($sku);
    }

    public function save(Product $product): void
    {
        $this->items[$product->sku] = $product;
    }
}