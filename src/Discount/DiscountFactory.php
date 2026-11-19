<?php
declare(strict_types=1);

namespace App\Discount;

use App\Domain\Currency;
use App\Domain\Money;
use InvalidArgumentException;

final class DiscountFactory
{
    public static function fromPromoCode(?string $code): DiscountPolicy
    {
        return match (true) {
            $code === null, $code === ''  => new NoDiscount(),
            $code === 'WELCOME5'          => new FixedDiscount(Money::of('5', Currency::BYN)),
            (bool) preg_match('/^SALE(\d{1,2})$/', $code, $m)
            => new PercentDiscount((int) $m[1]),
            $code === 'BLACKFRIDAY'       => new CappedPercentDiscount(50, Money::of('100', Currency::BYN)),
            default => throw new InvalidArgumentException("Неизвестный промокод: $code"),
        };
    }
}