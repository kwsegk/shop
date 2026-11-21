<?php
declare(strict_types=1);

namespace App\Repository\OrmRepository;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Models\ProductRecord;
use App\Repository\ProductRepository;
use Phalcon\Db\Adapter\Pdo\Mysql;
use RuntimeException;

final class OrmProductRepository implements ProductRepository
{
    public function __construct(private Mysql $db) {}

    public function findBySku(string $sku): ?Product
    {
        $record = $this->findRecord($sku);
        return $record === null ? null : $this->toDomain($record);
    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        $record = $this->findRecord($sku, forUpdate: true);
        return $record === null ? null : $this->toDomain($record);
    }

    private function findRecord(string $sku, bool $forUpdate = false): ?ProductRecord
    {
        return ProductRecord::findFirst([
            'conditions' => 'sku = :sku:',
            'bind' => ['sku' => $sku],
            'for_update' => $forUpdate,
        ]);
    }

    public function save(Product $product): void
    {
        $record = $this->findRecord($product->sku) ?? new ProductRecord();
        $this->fillModel($record, $product);

        if (!$record->save()) {
            throw new RuntimeException(
                'Не удалось сохранить товар'
            );
        }
    }

    public function updatePrice(Product $product): void
    {
        $this->db->execute('UPDATE products SET price_amount = ? WHERE sku = ?', [
            $product->price()->amount,
            $product->sku,
        ]);
    }

    public function updateStock(Product $product): void
    {
        $this->db->execute('UPDATE products SET stock = ? WHERE sku = ?', [
            $product->stock(),
            $product->sku,
        ]);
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
