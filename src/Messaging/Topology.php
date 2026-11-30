<?php
declare(strict_types=1);

namespace App\Messaging;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final class Topology
{
    public static function declare(AMQPChannel $channel, BrokerConfig $config): void
    {
        $channel->exchange_declare($config->deadExchange, 'direct', false, true, false);

        $channel->queue_declare($config->failedQueue, false, true, false, false, false,
            new AMQPTable(['x-queue-type' => 'quorum', 'x-delivery-limit' => -1]));
        $channel->queue_bind($config->failedQueue, $config->deadExchange, $config->routingKey);

        $channel->queue_declare($config->workQueue, false, true, false, false, false, new AMQPTable([
            'x-queue-type' => 'quorum',
            'x-overflow' => 'reject-publish',
            'x-dead-letter-strategy' => 'at-least-once',
            'x-dead-letter-exchange' => $config->deadExchange,
            'x-dead-letter-routing-key' => $config->routingKey,
        ]));
    }
}
