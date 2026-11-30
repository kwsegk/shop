<?php
declare(strict_types=1);

namespace App\Messaging;

use Closure;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Throwable;

final readonly class Broker
{
    public function __construct(public BrokerConfig $config) {}

    /** @param Closure(AMQPStreamConnection): mixed $work */
    public function using(Closure $work): mixed
    {
        $connection = new AMQPStreamConnection(
            $this->config->host, $this->config->port,
            $this->config->user, $this->config->password, $this->config->vhost,
            connection_timeout: 3.0, read_write_timeout: 20.0, keepalive: true,
            heartbeat: 10, channel_rpc_timeout: 5.0,
        );

        try {
            return $work($connection);
        } finally {
            try {
                $connection->close();
            } catch (Throwable $error) {
                Log::write('broker.close_failed', ['error' => $error::class]);
                $connection->getIO()->close();
            }
        }
    }
}
