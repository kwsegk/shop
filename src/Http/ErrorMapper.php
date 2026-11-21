<?php
declare(strict_types=1);

namespace App\Http;

use App\Domain\Exception\OutOfStockException;
use App\Domain\Exception\EmailAlreadyRegistered;
use App\Domain\Exception\ProductNotSellableException;
use App\Domain\Exception\ShopException;
use DomainException;
use InvalidArgumentException;
use JsonException;
use OutOfBoundsException;
use Throwable;

final class ErrorMapper
{
    public static function map(Throwable $e): array
    {
        return match (true) {
            $e instanceof HttpException => [
                $e->status,
                $e->details === []
                    ? ['error' => $e->getMessage()]
                    : ['error' => $e->getMessage(), 'details' => $e->details],
            ],
            $e instanceof JsonException => [400, ['error' => 'Некорректный JSON']],
            $e instanceof OutOfBoundsException => [404, ['error' => $e->getMessage()]],
            $e instanceof OutOfStockException,
                $e instanceof EmailAlreadyRegistered,
                $e instanceof ProductNotSellableException => [409, ['error' => $e->getMessage()]],
            $e instanceof ShopException,
                $e instanceof InvalidArgumentException,
                $e instanceof DomainException => [422, ['error' => $e->getMessage()]],
            default => [500, ['error' => 'Внутренняя ошибка сервера']],
        };
    }
}
