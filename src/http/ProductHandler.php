<?php
declare(strict_types=1);

namespace App\http;

use App\Domain\Money;
use App\Domain\Product;
use InvalidArgumentException;
use OutOfBoundsException;
use Phalcon\Di\Injectable;

final class ProductHandler extends Injectable
{
    public function index()
    {
        $page = $this->positiveIntQuery('page', 1, 100000);
        $limit = $this->positiveIntQuery('limit', 20, 100);
        $category = $this->request->getQuery('category');

        if ($category !== null && (!is_string($category) || $category === '')) {
            throw new InvalidArgumentException('category должна быть непустой строкой');
        }

        $offset = ($page - 1) * $limit;
        $catalog = $this->di->get('catalogQuery');
        return $this->response->setJsonContent([
            'page' => $page,
            'limit' => $limit,
            'items' => $catalog->products($limit, $offset, $category),
        ]);
    }

    public function show(string $sku)
    {
        $product = $this->findOrFail($sku);
        return $this->response->setJsonContent($this->toArray($product));
    }

    public function changePrice(string $sku)
    {
        $body = JsonBody::read($this->request);
        $price = $body['price'] ?? null;
        if (!is_string($price)) {
            throw new InvalidArgumentException('Поле price обязательно: строка вида "19.99"');
        }

        $product = $this->findOrFail($sku);
        $product->changePrice(Money::of($price, $product->price()->currency));
        $this->products->save($product);
        return $this->response->setJsonContent($this->toArray($product));
    }

    public function changeStock(string $sku)
    {
        $body = JsonBody::read($this->request);
        $stock = $body['stock'] ?? null;
        if (!is_int($stock)) {
            throw new InvalidArgumentException('Поле stock обязательно и должно быть целым числом');
        }

        $product = $this->findOrFail($sku);
        $product->changeStock($stock);
        $this->products->save($product);
        return $this->response->setJsonContent($this->toArray($product));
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
            'price' => $product->price()->format(),
            'stock' => $product->stock(),
        ];
    }

    private function positiveIntQuery(string $name, int $default, int $max): int
    {
        $raw = $this->request->getQuery($name);
        if ($raw === null) {
            return $default;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => $max],
        ]);
        if ($value === false) {
            throw new InvalidArgumentException(
                "$name должно быть целым числом от 1 до $max"
            );
        }
        return $value;
    }
}
