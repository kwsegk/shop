<?php
declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\OutOfStockException;
use App\Domain\Exception\ProductNotSellableException;
use InvalidArgumentException;

final class Product
{
    use HasTimestamps;

    private static int $created = 0;

    public function __construct(
        public readonly string $sku,
        private string         $name,
        private Money          $price,
        private int            $stock = 0,
        private ProductStatus  $status = ProductStatus::Draft,
    )
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Пустое название');
        }
        if ($stock < 0) {
            throw new InvalidArgumentException('Остаток не может быть отрицательным');
        }
        self::$created++;
        $this->touch();
    }

    public function name(): string
    {
        return $this->name;
    }

    public function price(): Money
    {
        return $this->price;
    }

    public function stock(): int
    {
        return $this->stock;
    }

    public function status(): ProductStatus
    {
        return $this->status;
    }

    public function activate(): void
    {
        $this->status = ProductStatus::Active;
        $this->touch();
    }

    public function changePrice(Money $newPrice): void
    {
        $this->price = $newPrice;
        $this->touch();
    }

    public function changeStock(int $newStock): void
    {
        if ($newStock < 0) {
            throw new InvalidArgumentException("Склад не может быть отрицательным: $newStock");
        }
        $this->stock = $newStock;
        $this->touch();
    }
    public function reserve(int $qty): Money
    {
        if (!$this->status->canBeSold()) {
            throw ProductNotSellableException::withStatus($this->sku, $this->status);
        }

        if ($qty <= 0) {
            throw new InvalidArgumentException("Количество должно быть больше нуля, получено $qty");
        }

        if ($qty > $this->stock) {
            throw OutOfStockException::forProduct($this->sku, $qty, $this->stock);
        }

        $this->stock -= $qty;
        $this->touch();
        return $this->price->multiply($qty);
    }

    public static function CreatedCount(): int
    {
        return self::$created;
    }
}