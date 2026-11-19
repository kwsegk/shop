<?php
declare(strict_types=1);

namespace App\Service;

use App\Cart\Cart;
use App\Database\TransactionManager;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use DomainException;
use OutOfBoundsException;

final class OrderService
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private TransactionManager $transactions,
    ) {}

    public function place(Cart $cart): int
    {
        if (count($cart) === 0) {
            throw new DomainException('Нельзя оформить пустую корзину');
        }

        return $this->transactions->transactional(function () use ($cart): int {
            foreach ($cart as $sku => $item) {
                $product = $this->products->findBySkuForUpdate($sku)
                    ?? throw new OutOfBoundsException("Товар $sku не найден");
                $product->reserve($item->qty);
                $this->products->save($product);
            }
            return $this->orders->add($cart);
        });
    }
}