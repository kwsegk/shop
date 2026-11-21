<?php
declare(strict_types=1);

namespace App\Cart;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Checkout;
use Countable;
use App\Domain\Exception\CurrencyMismatchException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;
use ArrayIterator;

final class Cart implements Countable, IteratorAggregate, JsonSerializable
{
    private array $items = [];

    public function __construct(private Currency $currency, private ?Checkout $checkout = null) {}

    public function add(Product $product, int $qty = 1): void
    {
        CartItem::validateQuantity($qty);
        if ($product->price()->currency !== $this->currency) {
            throw CurrencyMismatchException::between($this->currency, $product->price()->currency);
        }
        $sku = $product->sku;
        if (isset($this->items[$sku])) {
            $this->items[$sku] = $this->items[$sku]->withQty($this->items[$sku]->qty + $qty);
        } else {
            $this->items[$sku] = new CartItem($product, $qty);
        }
    }

    public function remove(string $sku): void
    {
        unset($this->items[$sku]);
    }

    public function total(): Money
    {
        $total = Money::zero($this->currency);
        foreach ($this->items as $item) {
            $total = $total->add($item->total());
        }
        return $this->checkout?->total($total) ?? $total;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function jsonSerialize(): array
    {
        $lines = [];
        foreach($this->items as $sku => $item) {
            $lines[] = [
                'sku'   => $sku,
                'name'  => $item->product->name(),
                'qty'   => $item->qty,
                'total' => $item->total()->format(),
            ];
        }
        return ['items' => $lines, 'total' => $this->total()->format()];
    }
}
