<?php
declare(strict_types=1);

namespace App\Http;

use App\Cart\Cart;
use App\Checkout;
use App\Discount\DiscountFactory;
use App\Domain\Currency;
use App\Repository\ProductRepository;
use App\Service\OrderService;
use InvalidArgumentException;
use OutOfBoundsException;
use Phalcon\Http\Request;
use Phalcon\Http\ResponseInterface;
use stdClass;

final class OrderHandler
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly OrderService $orderService,
        private readonly Request $request,
        private readonly ResponseInterface $response,
    ) {}

    public function placeOrder(): ResponseInterface
    {
        $body = JsonBody::read($this->request);

        $currencyValue = $body['currency'] ?? null;
        if (!is_string($currencyValue)) {
            throw new InvalidArgumentException('Поле currency обязательно: BYN или USD');
        }
        $currency = Currency::tryFrom($currencyValue)
            ?? throw new InvalidArgumentException('Поле currency обязательно: BYN или USD');

        $items = $body['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === []) {
            throw new InvalidArgumentException('Поле items обязательно: непустой список позиций');
        }

        $promo = $body['promoCode'] ?? null;
        if ($promo !== null && !is_string($promo)) {
            throw new InvalidArgumentException('Поле promoCode должно быть строкой');
        }
        $cart = new Cart($currency, new Checkout(DiscountFactory::fromPromoCode($promo)));
        foreach ($items as $i => $item) {
            if (!$item instanceof stdClass) {
                throw new InvalidArgumentException("items[$i] должен быть объектом с sku и qty");
            }
            $sku = $item->sku ?? null;
            $qty = $item->qty ?? null;
            if (!is_string($sku) || $sku === '' || !is_int($qty) || $qty <= 0) {
                throw new InvalidArgumentException(
                    "items[$i]: нужны sku (непустая строка) и qty (положительное целое число)"
                );
            }
            $product = $this->products->findBySku($sku)
                ?? throw new OutOfBoundsException("Товар $sku не найден");
            $cart->add($product, $qty);
        }

        $orderId = $this->orderService->place($cart);
        $this->response->setStatusCode(201);
        return $this->response->setJsonContent([
            'id' => $orderId,
            'total' => $cart->total()->format(),
        ]);
    }
}
