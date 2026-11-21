<?php
declare(strict_types=1);

namespace Tests;

use App\Cart\Cart;
use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductCollection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DomainBoundariesTest extends TestCase
{
    public function testMoneyAcceptsTheDatabaseLimit(): void
    {
        $money = Money::of('00042949672.95', Currency::BYN);
        self::assertSame(Money::MAX_AMOUNT, $money->amount);
        self::assertSame('42949672.95', $money->decimal());
    }

    public function testMoneyRejectsOverflowInMultiplication(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of('42', Currency::BYN)->multiply(PHP_INT_MAX);
    }

    public function testQuantityValidationAppliesToAnExistingLine(): void
    {
        $product = new Product('TEST-01', 'Чашка', Money::of('10', Currency::BYN));
        $cart = new Cart(Currency::BYN);
        $cart->add($product, 2);

        $this->expectException(InvalidArgumentException::class);
        $cart->add($product, 0);
    }

    public function testCartKeepsItsPriceAfterTheProductIsChanged(): void
    {
        $product = new Product('TEST-01', 'Чашка', Money::of('10', Currency::BYN));
        $cart = new Cart(Currency::BYN);
        $cart->add($product, 2);
        $product->changePrice(Money::of('15', Currency::BYN));
        $cart->add($product, 1);

        self::assertSame(3000, $cart->total()->amount);
    }

    public function testProductCollectionSupportsLookupIterationAndRemoval(): void
    {
        $product = new Product('TEST-01', 'Чашка', Money::of('10', Currency::BYN));
        $collection = new ProductCollection();
        $collection[] = $product;
        $collection['TEST-01'] = $product;

        self::assertCount(1, $collection);
        self::assertSame($product, $collection['TEST-01']);
        self::assertSame(['TEST-01' => $product], iterator_to_array($collection));

        unset($collection['TEST-01']);
        self::assertFalse(isset($collection['TEST-01']));
    }
}
