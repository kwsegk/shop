<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$connection = new AMQPStreamConnection(
    getenv('RABBITMQ_HOST'),
    (int) getenv('RABBITMQ_PORT'),
    getenv('RABBITMQ_USER'),
    getenv('RABBITMQ_PASSWORD')
);

$channel = $connection->channel();

$channel->exchange_declare(
    'shop.tasks',
    'direct',
    false,
    true,
    false
);

$channel->queue_declare(
    'shop.receipts',
    false,
    true,
    false,
    false
);

$channel->queue_bind(
    'shop.receipts',
    'shop.tasks',
    'order.receipt'
);

$data = [
    'type' => 'order.receipt.generate',
    'orderId' => 42,
];

$message = new AMQPMessage(
    json_encode($data, JSON_THROW_ON_ERROR),
    [
        'content_type' => 'application/json',
        'delivery_mode' => 2,
    ]
);

$channel->basic_publish(
    $message,
    'shop.tasks',
    'order.receipt'
);

echo "Сообщение отправлено\n";

$channel->close();
$connection->close();