<?php
declare(strict_types=1);

namespace App\Discount;
use App\Domain\Money;

abstract class AbstractDiscount implements DiscountPolicy{
    final public function apply(Money $price): Money
    {
        $discount = $this -> discountFor($price);

        if($discount->isGreaterThan($price)){
            return Money::zero($price->currency);
        }

        return $price->subtract($discount);
    }

    abstract protected function discountFor(Money $price): Money;
}