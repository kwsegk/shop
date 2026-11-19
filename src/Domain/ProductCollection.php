<?php
declare(strict_types=1);

namespace App\Domain;

use ArrayAccess;
use ArrayIterator;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use OutOfBoundsException;
use Traversable;

final class ProductCollection implements ArrayAccess, Countable, IteratorAggregate
{
    private array $items = [];

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): Product
    {
        return $this->items[$offset]
            ?? throw new OutOfBoundsException("Товара $offset нет в каталоге");
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!$value instanceof Product) {
            throw new InvalidArgumentException('В каталог можно положить только Product');
        }
        if ($offset !== null && $offset !== $value->sku) {
            throw new InvalidArgumentException("Ключ $offset не совпадает с SKU {$value->sku}");
        }
        $this->items[$value->sku] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->items[$offset]);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }
}
