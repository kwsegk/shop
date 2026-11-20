<?php

namespace App\Repository;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Models\ProductRecord;

final class OrmProductRepository implements ProductRepository
{
    public function findBySku(string $sku): ?Product
    {
        $record = ProductRecord::findFirst([
            'conditions' => 'sku = :sku',
            'bind' => [
                'sku' => $sku
            ]
        ]);

        if ($record === null) {
            return null;
        }


    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        // TODO: Implement findBySkuForUpdate() method.
    }

    public function save(Product $product): void
    {
        // TODO: Implement save() method.
    }

    private function toDomain(ProductRecord $record): Product
    {
        return new Product(
            $record->sku,
            $record->name,
            new Money(
                (int) $record->price_amount,
                Currency::from($record->currency)
            ),
            (int) $record->stock,
            ProductStatus::from($record->status)
        );
    }
}