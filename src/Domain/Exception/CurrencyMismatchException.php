<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\Currency;
use LogicException;

final class CurrencyMismatchException extends LogicException implements ShopException
{
    public static function between(Currency $a, Currency $b): self
    {
        return new self("Нельзя смешивать валюты: {$a->value} и {$b->value}");
    }
}