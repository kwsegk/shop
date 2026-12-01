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
$channel->basic_qos(0, 1, false);

$callback = function (AMQPMessage $message) {
    $text = $message->getBody();
    $line = $text . PHP_EOL;
    $written = file_put_contents('/tmp/shop-orders.log', $line, FILE_APPEND | LOCK_EX);

    if ($written !== strlen($line)) {
        throw new RuntimeException('Не удалось записать сообщение в файл');
    }

    // Подтверждаем обработку после полной записи строки.
    $message->ack();
    echo "Получено: $text\n";
};

$channel->basic_consume($queue, no_ack: false, callback: $callback);

echo "Ожидаем сообщения...\n";

while ($channel->is_consuming()) {
    $channel->wait();
}

$channel->close();
$connection->close();
