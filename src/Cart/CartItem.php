<?php
declare(strict_types=1);

namespace App\Cart;

use App\Domain\Money;
use App\Domain\Product;
use InvalidArgumentException;

final class CartItem
{
    public function __construct(
        public readonly Product $product,
        public readonly int $qty,
    ) {
        if ($qty <= 0) {
            throw new InvalidArgumentException("Количество должно быть больше нуля, получено $qty");
        }
    }

    public function withQty(int $qty): self
    {
        return new self($this->product, $qty);
    }

    public function total(): Money
    {
        return $this->product->price()->multiply($this->qty);
    }
}