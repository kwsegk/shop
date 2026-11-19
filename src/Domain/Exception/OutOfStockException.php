<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use DomainException;

final class OutOfStockException extends DomainException implements ShopException
{
    private function __construct(
        string $message,
        public readonly string $sku,
        public readonly int $requested,
        public readonly int $available,
    ) {
        parent::__construct($message);
    }

    public static function forProduct(string $sku, int $requested, int $available): self
    {
        return new self(
            "Нет $requested шт. товара $sku, на складе $available",
            $sku,
            $requested,
            $available,
        );
    }
}