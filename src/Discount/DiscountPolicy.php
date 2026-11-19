<?php
declare(strict_types=1);

namespace App\Discount;
use App\Domain\Money;

interface DiscountPolicy{
    public function apply(Money $price): Money;
    public function describe(): string;
}