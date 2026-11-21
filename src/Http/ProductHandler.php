<?php
declare(strict_types=1);

namespace App\Http;

use App\Domain\Money;
use App\Domain\Product;
use App\Repository\ProductRepository;
use InvalidArgumentException;
use OutOfBoundsException;
use Phalcon\Http\Request;
use Phalcon\Http\ResponseInterface;

final class ProductHandler
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly Request $request,
        private readonly ResponseInterface $response,
    ) {}

    public function show(string $sku): ResponseInterface
    {
        $product = $this->findOrFail($sku);
        if (!$product->status()->canBeSold()) {
            throw HttpException::notFound("Товар $sku");
        }
        return $this->response->setJsonContent($this->toArray($product));
    }

    public function changePrice(string $sku): ResponseInterface
    {
        $body = JsonBody::read($this->request);
        $price = $body['price'] ?? null;
        if (!is_string($price)) {
            throw new InvalidArgumentException('Поле price обязательно: строка вида "19.99"');
        }

        $product = $this->findOrFail($sku);
        $product->changePrice(Money::of($price, $product->price()->currency));
        $this->products->updatePrice($product);
        return $this->response->setJsonContent($this->toArray($this->findOrFail($sku)));
    }

    public function changeStock(string $sku): ResponseInterface
    {
        $body = JsonBody::read($this->request);
        $stock = $body['stock'] ?? null;
        if (!is_int($stock)) {
            throw new InvalidArgumentException('Поле stock обязательно и должно быть целым числом');
        }

        $product = $this->findOrFail($sku);
        $product->changeStock($stock);
        $this->products->updateStock($product);
        return $this->response->setJsonContent($this->toArray($this->findOrFail($sku)));
    }

    private function findOrFail(string $sku): Product
    {
        return $this->products->findBySku($sku)
            ?? throw new OutOfBoundsException("Товар $sku не найден");
    }

    private function toArray(Product $product): array
    {
        return [
            'sku' => $product->sku,
            'name' => $product->name(),
            'price' => $product->price()->decimal(),
            'currency' => $product->price()->currency->value,
            'stock' => $product->stock(),
        ];
    }
}
