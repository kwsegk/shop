<?php
declare (strict_types=1);

namespace App\Discount;
use App\Domain\Money;

final class CappedPercentDiscount extends PercentDiscount
{
    public function __construct(int $percent, private Money $cap)
    {
        parent::__construct($percent);
    }

    protected function discountFor(Money $price): Money
    {
        $discount = parent::discountFor($price);

        if ($discount->isGreaterThan($this->cap)) {
            return $this->cap;
        }

        return $discount;
    }

    public function describe(): string
    {
        return parent::describe() . ', но не больше ' . $this->cap->format();
    }
}