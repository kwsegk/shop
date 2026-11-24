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

$channel->basic_qos(null, 1, null);

$callback = function (AMQPMessage $message): void {
    $data = json_decode(
        $message->getBody(),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    echo "Создаём чек заказа №{$data['orderId']}\n";

    $message->ack();
};

$channel->basic_consume(
    'shop.receipts',
    '',
    false,
    false, // manual ACK
    false,
    false,
    $callback
);

echo "Worker ожидает сообщения...\n";

while ($channel->is_consuming()) {
    $channel->wait();
}