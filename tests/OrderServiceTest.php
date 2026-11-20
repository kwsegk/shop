<?php
declare(strict_types=1);

namespace Tests;

use App\Cart\Cart;
use App\Database\TransactionManager;
use App\Domain\Currency;
use App\Domain\Exception\OutOfStockException;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Repository\InMemoryRepository\InMemoryProductRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\OrderService;
use DomainException;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Tests\Fake\ImmediateTransactionManager;
use Tests\Fake\InMemoryOrderRepository;

final class OrderServiceTest extends TestCase{
    private ProductRepository $products;
    private OrderRepository $orders;

    private TransactionManager $transaction;

    private OrderService $service;

    private Product $kettle;

    protected function setUp(): void
    {
        $this->products = new InMemoryProductRepository();
        $this->orders   = new InMemoryOrderRepository();
        $this->transaction = new ImmediateTransactionManager();

        $this->service = new OrderService(
            $this->products,
            $this->orders,
            $this->transaction,
        );

        $this->kettle = new Product('TT-1', 'Чайник', Money::of('20.00', Currency::BYN), 5, ProductStatus::Active);
        $this->products->save($this->kettle);
    }

    public function testPlaceReducesStockAndSavesOrder(): void
    {
        $cart = new Cart(Currency::BYN);
        $cart->add($this->kettle,2);

        $orderId = $this->service->place($cart);

        $this->assertSame(1, $orderId);
        $this->assertSame(3, $this->products->findBySku('TT-1')->stock());
        $this->assertCount(1, $this->orders->items);
    }

    public function testPlaceEmptyCartRejected(): void
    {
        $cart = new Cart(Currency::BYN);
        $this->expectException(DomainException::class);
        $this->service->place($cart);
    }

    public function testPlaceMoreThanAvailable(): void
    {
        $cart = new Cart(Currency::BYN);
        $cart->add($this->kettle,10);
        $this->expectException(OutOfStockException::class);
        $this->service->place($cart);
    }

    public function testItemWasNotFound(): void
    {
        $kettle = new Product('TT-1', 'Чайник', Money::of('20.00', Currency::BYN), 5, ProductStatus::Active);
        $cart = new Cart(Currency::BYN);
        $cart->add($kettle);

        $products = $this->createStub(ProductRepository::class);
        $products->method('findBySkuForUpdate')->willReturn(null);

        $service = new OrderService(
            $products,
            $this->createStub(OrderRepository::class),
            new ImmediateTransactionManager(),
        );

        $this->expectException(OutOfBoundsException::class);

        $service->place($cart);
    }

    public function testOrderIsSavedOnceWithThisCart(): void
    {
        $kettle = new Product('TT-1', 'Чайник', Money::of('20.00', Currency::BYN), 5, ProductStatus::Active);
        $products = new InMemoryProductRepository();
        $products->save($kettle);

        $cart = new Cart(Currency::BYN);
        $cart->add($kettle, 2);

        $orders = $this->createMock(OrderRepository::class);
        $orders->expects($this->once())
            ->method('add')
            ->with($cart)
            ->willReturn(42);

        $service = new OrderService($products, $orders, new ImmediateTransactionManager());

        $orderId = $service->place($cart);

        $this->assertSame(42, $orderId);
    }

    public function testOrderIsNotSavedWhenOutOfStock(): void
    {
        $kettle = new Product('TT-1', 'Чайник', Money::of('20.00', Currency::BYN), 5, ProductStatus::Active);
        $products = new InMemoryProductRepository();
        $products->save($kettle);

        $cart = new Cart(Currency::BYN);
        $cart->add($kettle, 10);

        $orders = $this->createMock(OrderRepository::class);
        $orders->expects($this->never())->method('add');

        $service = new OrderService($products, $orders, new ImmediateTransactionManager());

        try {
            $service->place($cart);
            $this->fail('Ожидалось OutOfStockException');
        } catch (OutOfStockException) {

        }
    }
}