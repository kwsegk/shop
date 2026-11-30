<?php
declare(strict_types=1);

namespace App\Messaging;

use InvalidArgumentException;

final readonly class BrokerConfig
{
    public string $host;
    public int $port;
    public string $vhost;
    public string $user;
    public string $password;
    public string $deadExchange;
    public string $workQueue;
    public string $failedQueue;
    public string $routingKey;
    public int $prefetch;

    public function __construct(bool $admin = false)
    {
        $this->host = self::setting('RABBITMQ_HOST', '127.0.0.1');
        $this->port = self::number('RABBITMQ_PORT', 5672, 1, 65535);
        $this->vhost = self::setting('RABBITMQ_VHOST', '/shop');
        $this->user = self::setting($admin ? 'RABBITMQ_ADMIN_USER' : 'RABBITMQ_USER');
        $this->password = self::setting($admin ? 'RABBITMQ_ADMIN_PASSWORD' : 'RABBITMQ_PASSWORD');
        $this->deadExchange = self::setting('RABBITMQ_DLX', 'shop.dlx');
        $this->workQueue = self::setting('RABBITMQ_WORK_QUEUE', 'shop.receipts');
        $this->failedQueue = self::setting('RABBITMQ_FAILED_QUEUE', 'shop.failed');
        $this->routingKey = self::setting('RABBITMQ_ROUTING_KEY', 'order.receipt');
        $this->prefetch = self::number('RABBITMQ_PREFETCH', 1, 1, 100);
        if ($this->workQueue === $this->failedQueue) {
            throw new InvalidArgumentException('RabbitMQ work and failed queues must be distinct');
        }
    }

    private static function setting(string $name, ?string $default = null): string
    {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }

        return $default ?? throw new InvalidArgumentException("Missing $name");
    }

    private static function number(string $name, int $default, int $min, int $max): int
    {
        $value = filter_var(self::setting($name, (string) $default), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $value === false ? throw new InvalidArgumentException("Invalid $name") : $value;
    }
}
