<?php
namespace App\Discount;
use App\Domain\Money;
    final class NoDiscount implements DiscountPolicy
    {
        public function apply(Money $price): Money
        {
            return $price;
        }

        public function describe(): string
        {
            return 'Без скидки';
        }

    }