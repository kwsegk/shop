<?php
declare(strict_types=1);

namespace App\Discount;

use App\Domain\Money;
use InvalidArgumentException;
class PercentDiscount extends AbstractDiscount{
    public function __construct(protected int $percent) {
        if ($percent < 1 || $percent > 100) {
            throw new InvalidArgumentException("Процент должен быть от 1 до 100, получено $percent");
        }
    }

    protected function discountFor(Money $price): Money {
        return new Money(intdiv($price->amount * $this->percent, 100), $price->currency);
    }
    public function describe(): string
    {
        return "Скидка {$this->percent}%";
    }

}