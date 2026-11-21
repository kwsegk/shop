<?php
declare(strict_types=1);

namespace App\Repository\PdoRepository;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Repository\ProductRepository;
use PDO;

final class PdoProductRepository implements ProductRepository
{
    public function __construct(private PDO $pdo) {}

    public function findBySku(string $sku): ?Product
    {
        return $this->fetchOne('SELECT * FROM products WHERE sku = :sku', $sku);
    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        return $this->fetchOne('SELECT * FROM products WHERE sku = :sku FOR UPDATE', $sku);
    }

    public function save(Product $product): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (sku, name, price_amount, currency, stock, status)
             VALUES (:sku, :name, :price, :currency, :stock, :status)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name), price_amount = VALUES(price_amount),
                currency = VALUES(currency), stock = VALUES(stock), status = VALUES(status)'
        );
        $stmt->execute([
            'sku'      => $product->sku,
            'name'     => $product->name(),
            'price'    => $product->price()->amount,
            'currency' => $product->price()->currency->value,
            'stock'    => $product->stock(),
            'status'   => $product->status()->value,
        ]);
    }

    public function updatePrice(Product $product): void
    {
        $this->pdo->prepare('UPDATE products SET price_amount = ? WHERE sku = ?')
            ->execute([$product->price()->amount, $product->sku]);
    }

    public function updateStock(Product $product): void
    {
        $this->pdo->prepare('UPDATE products SET stock = ? WHERE sku = ?')
            ->execute([$product->stock(), $product->sku]);
    }

    private function fetchOne(string $sql, string $sku): ?Product
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['sku' => $sku]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->toProduct($row);
    }

    private function toProduct(array $row): Product
    {
        return new Product(
            $row['sku'],
            $row['name'],
            new Money((int) $row['price_amount'], Currency::from($row['currency'])),
            (int) $row['stock'],
            ProductStatus::from($row['status']),
        );
    }
}
