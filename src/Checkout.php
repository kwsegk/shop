<?php
declare(strict_types=1);

namespace App;
use App\Discount\DiscountPolicy;
use App\Domain\Money;
final class Checkout {
    public function __construct(private DiscountPolicy $discount){}

    public function total(Money $subtotal): Money
    {
        return $this->discount->apply($subtotal);
    }

    public function describe(): string{
        return $this->discount->describe();
    }
}