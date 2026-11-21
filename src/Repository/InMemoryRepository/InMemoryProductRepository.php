<?php
declare(strict_types=1);

namespace App\Repository\InMemoryRepository;

use App\Domain\Product;
use App\Repository\ProductRepository;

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

    public function updatePrice(Product $product): void
    {
        $this->items[$product->sku]->changePrice($product->price());
    }

    public function updateStock(Product $product): void
    {
        $this->items[$product->sku]->changeStock($product->stock());
    }
}
