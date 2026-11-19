<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use DomainException;
use App\Domain\ProductStatus;

final class ProductNotSellableException extends DomainException implements ShopException{
    public static function withStatus(string $sku, ProductStatus $status): self{
        return new self("Товар $sku нельзя продать: {$status->value}");
    }
}