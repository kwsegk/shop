<?php
declare(strict_types=1);

namespace Tests;

use App\Cart\Cart;
use App\Domain\Currency;
use App\Domain\Exception\CurrencyMismatchException;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CartTest extends TestCase
{
    private Product $product1;
    private Product $product2;

    private Cart $cart;

    protected function setUp(): void
    {
        $this->cart = new Cart(Currency::BYN);
        $this->product1 = new Product("TT-1","Чайник", Money::of('20.00', Currency::BYN), 5, ProductStatus::Active);
        $this->product2 = new Product("GWRA-2","Ноутбук", Money::of('210.00', Currency::BYN), 10, ProductStatus::Active);
    }

    public function testNewCartIsEmpty(): void
    {
        $this->assertCount(0, $this->cart);
    }

    public function testAddTwoItems(): void
    {
        $this->cart->add($this->product1, 2);
        $this->cart->add($this->product2);
        $this->assertSame(2, count($this->cart));
    }

    public function testAddSeveralTimes(): void
    {
        $this->cart->add($this->product1, 2);
        $this->cart->add($this->product1, 3);

        $items = iterator_to_array($this->cart);

        $this->assertCount(1, $items);
        $this->assertSame(5, $items['TT-1']->qty);
    }

    public function testSummary():void
    {
        $this->cart->add($this->product1);
        $this->cart->add($this->product2);

        $total = $this->cart->total();

        $this->assertSame(23000, $total->amount);
    }

    public function testRemoveItem(): void
    {
        $this->cart->add($this->product1);
        $this->cart->add($this->product2);
        $this->cart->remove('TT-1');

        $items = iterator_to_array($this->cart);

        $this->assertArrayHasKey('GWRA-2', $items);
        $this->assertSame(1, count($this->cart));
    }

    public function testAddItemWithOtherCurrency(): void
    {
        $this->expectException(CurrencyMismatchException::class);
        $product3 = new Product("TT-1","Чайник", Money::of('20.00', Currency::USD), 5, ProductStatus::Active);
        $this->cart->add($product3);
    }

    public function testAddZeroItems(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->cart->add($this->product1, 0);
    }
}