<?php
declare(strict_types=1);

namespace App\Domain;

use App\Domain\Exception\OutOfStockException;
use App\Domain\Exception\CurrencyMismatchException;
use App\Domain\Exception\ProductNotSellableException;
use InvalidArgumentException;

final class Product
{
    use HasTimestamps;

    public const MAX_STOCK = 4_294_967_295;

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
        self::validateStock($stock);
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
        self::validateStock($newStock);
        $this->stock = $newStock;
        $this->touch();
    }
    public function reserve(int $qty, ?Money $unitPrice = null): Money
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

        $unitPrice ??= $this->price;
        if ($unitPrice->currency !== $this->price->currency) {
            throw CurrencyMismatchException::between($unitPrice->currency, $this->price->currency);
        }
        $total = $unitPrice->multiply($qty);
        $this->stock -= $qty;
        $this->touch();
        return $total;
    }

    private static function validateStock(int $stock): void
    {
        if ($stock < 0 || $stock > self::MAX_STOCK) {
            throw new InvalidArgumentException('Остаток выходит за допустимый предел');
        }
    }

    public static function CreatedCount(): int
    {
        return self::$created;
    }
}
