<?php

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$connection = new AMQPStreamConnection(
    getenv('RABBITMQ_HOST') ?: 'rabbitmq',
    (int) (getenv('RABBITMQ_PORT') ?: 5672),
    getenv('RABBITMQ_USER'),
    getenv('RABBITMQ_PASSWORD'),
    getenv('RABBITMQ_VHOST') ?: '/shop'
);

$channel = $connection->channel();
$queue = getenv('RABBITMQ_WORK_QUEUE') ?: 'shop.receipts';
$channel->queue_declare($queue, durable: true, auto_delete: false);

$orderId = $argv[1] ?? '123';
$message = new AMQPMessage("Создан заказ #$orderId", [
    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
]);

// В Default Exchange имя очереди служит ключом маршрутизации.
$channel->basic_publish($message, '', $queue);

$channel->close();
$connection->close();

echo "Сообщение отправлено\n";
