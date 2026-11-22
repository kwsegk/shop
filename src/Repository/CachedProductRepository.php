<?php
declare(strict_types=1);

namespace App\Repository;

use App\Domain\Currency;
use App\Domain\Money;
use App\Domain\Product;
use App\Domain\ProductStatus;
use InvalidArgumentException;
use JsonException;
use Redis;
use RedisException;
use TypeError;
use ValueError;

final class CachedProductRepository implements ProductRepository
{
    private const TTL = 60;

    public function __construct(
        private readonly ?Redis $redis,
        private readonly ProductRepository $products,
    ) {}

    public function findBySku(string $sku): ?Product
    {
        if ($this->redis === null) {
            return $this->products->findBySku($sku);
        }

        $key = $this->key($sku);
        $value = $this->cache($key, static fn (Redis $redis) => $redis->get($key));
        if (is_string($value)) {
            try {
                $data = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
                if (!is_array($data) || ($data['sku'] ?? null) !== $sku) {
                    throw new InvalidArgumentException('Неверный SKU в кеше товара');
                }

                return new Product(
                    $data['sku'],
                    $data['name'] ?? null,
                    new Money($data['amount'] ?? null, Currency::from($data['currency'] ?? null)),
                    $data['stock'] ?? null,
                    ProductStatus::from($data['status'] ?? null),
                );
            } catch (JsonException | InvalidArgumentException | TypeError | ValueError $e) {
                error_log("Redis: чтение $key: " . $e->getMessage());
            }
        }

        $product = $this->products->findBySku($sku);
        // MySQL can match an alias under its collation. Cache the canonical SKU only.
        if ($product !== null && $product->sku === $sku) {
            $this->cache($key, static function (Redis $redis) use ($key, $product): void {
                $value = json_encode([
                    'sku' => $product->sku,
                    'name' => $product->name(),
                    'amount' => $product->price()->amount,
                    'currency' => $product->price()->currency->value,
                    'stock' => $product->stock(),
                    'status' => $product->status()->value,
                ], JSON_THROW_ON_ERROR);

                if (!$redis->setEx($key, self::TTL, $value)) {
                    throw new RedisException($redis->getLastError() ?: 'SETEX завершился ошибкой');
                }
            });
        }

        return $product;
    }

    public function findBySkuForUpdate(string $sku): ?Product
    {
        return $this->products->findBySkuForUpdate($sku);
    }

    public function save(Product $product): void
    {
        $this->products->save($product);
        if ($this->redis !== null) {
            // An upsert can keep the SKU already stored in MySQL.
            $saved = $this->products->findBySku($product->sku);
            $this->invalidate($saved?->sku ?? $product->sku);
        }
    }

    public function updatePrice(Product $product): void
    {
        $this->products->updatePrice($product);
        $this->invalidate($product->sku);
    }

    public function updateStock(Product $product): void
    {
        $this->products->updateStock($product);
        $this->invalidate($product->sku);
    }

    public function invalidate(string $sku): void
    {
        if ($this->redis === null) {
            return;
        }

        $key = $this->key($sku);
        $this->cache($key, static function (Redis $redis) use ($key): void {
            if ($redis->del($key) === false) {
                throw new RedisException($redis->getLastError() ?: 'DEL завершился ошибкой');
            }
        });
    }

    private function cache(string $key, callable $operation): mixed
    {
        try {
            $this->redis->clearLastError();
            $result = $operation($this->redis);
            $error = $this->redis->getLastError();
            if ($error !== null) {
                throw new RedisException($error);
            }

            return $result;
        } catch (RedisException | JsonException $e) {
            error_log("Redis: $key: " . $e->getMessage());
            return null;
        }
    }

    private function key(string $sku): string
    {
        return 'shop:product:v1:' . $sku;
    }
}
