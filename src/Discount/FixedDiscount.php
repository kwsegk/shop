<?php
declare(strict_types=1);

namespace App\Discount;
use App\Domain\Money;
final class FixedDiscount extends AbstractDiscount {
    public function __construct(private Money $value)
    {
    }

    protected function discountFor(Money $price): Money {
        return $this->value;
    }

    public function describe(): string
    {
        return 'Минус' . $this->value->format();
    }
}