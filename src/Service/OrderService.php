<?php
declare(strict_types=1);

namespace App\Service;

use App\Cart\Cart;
use App\Database\TransactionManager;
use App\Messaging\Outbox;
use App\Messaging\ReceiptTask;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use Closure;
use DomainException;
use OutOfBoundsException;

final class OrderService
{
    public function __construct(
        private ProductRepository $products,
        private OrderRepository $orders,
        private TransactionManager $transactions,
        private ?Closure $invalidateProduct = null,
        private ?Outbox $outbox = null,
    ) {}

    public function place(Cart $cart): int
    {
        if (count($cart) === 0) {
            throw new DomainException('Нельзя оформить пустую корзину');
        }

        $cart->total();
        $items = iterator_to_array($cart);
        ksort($items, SORT_STRING);

        [$orderId, $updatedSkus] = $this->transactions->transactional(function () use ($cart, $items): array {
            $updatedSkus = [];
            foreach ($items as $item) {
                $sku = $item->product->sku;
                $product = $this->products->findBySkuForUpdate($sku)
                    ?? throw new OutOfBoundsException("Товар $sku не найден");
                $product->reserve($item->qty, $item->unitPrice);
                $this->products->updateStock($product);
                $updatedSkus[] = $product->sku;
            }
            $orderId = $this->orders->add($cart);
            if ($this->outbox !== null) {
                $this->outbox->add(ReceiptTask::forOrder($orderId));
            }

            return [$orderId, $updatedSkus];
        });

        foreach ($updatedSkus as $sku) {
            $this->invalidateProduct?->__invoke($sku);
        }

        return $orderId;
    }
}
