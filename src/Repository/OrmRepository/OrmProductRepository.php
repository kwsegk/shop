<?php
declare(strict_types=1);

namespace App\Repository\OrmRepository;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Models\ProductRecord;
use App\Repository\ProductRepository;
use RuntimeException;

final class OrmProductRepository implements ProductRepository
{
    public function findBySku(string $sku): ?Product
    {
        $record = ProductRecord::findFirst([
            'conditions' => 'sku = :sku:',
            'bind' => [
                'sku' => $sku
            ]
        ]);

        if ($record === null) {
            return null;
        }

        return $this->toDomain($record);
    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        $record = ProductRecord::findFirst([
            'conditions' => 'sku = :sku:',
            'bind' => [
                'sku' => $sku
            ],
            'for_update' => true
        ]);

        if ($record === null) {
            return null;
        }

        return $this->toDomain($record);
    }

    public function save(Product $product): void
    {
        $record = ProductRecord::findFirst([
            'conditions' => 'sku = :sku:',
            'bind' => [
                'sku' => $product->sku,
            ],
        ]);

        if ($record === null) {
            $record = new ProductRecord();
        }

        $this->fillModel($record, $product);

        if (!$record->save()) {
            throw new RuntimeException(
                'Не удалось сохранить товар'
            );
        }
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

    private function fillModel(
        ProductRecord $record,
        Product $product
    ): void {
        $record->sku = $product->sku;
        $record->name = $product->name();
        $record->price_amount = $product->price()->amount;
        $record->currency = $product->price()->currency->value;
        $record->stock = $product->stock();
        $record->status = $product->status()->value;
    }
}