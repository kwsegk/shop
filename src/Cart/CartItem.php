<?php
declare(strict_types=1);

namespace App\Cart;

use App\Domain\Money;
use App\Domain\Product;
use InvalidArgumentException;

final class CartItem
{
    public readonly Money $unitPrice;

    public function __construct(
        public readonly Product $product,
        public readonly int $qty,
        ?Money $unitPrice = null,
    ) {
        self::validateQuantity($qty);
        $this->unitPrice = $unitPrice ?? $product->price();
    }

    public static function validateQuantity(int $qty): void
    {
        if ($qty <= 0 || $qty > Product::MAX_STOCK) {
            throw new InvalidArgumentException('Количество выходит за допустимый предел');
        }
    }

    public function withQty(int $qty): self
    {
        return new self($this->product, $qty, $this->unitPrice);
    }

    public function total(): Money
    {
        return $this->unitPrice->multiply($this->qty);
    }
}
