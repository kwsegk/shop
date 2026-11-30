<?php
declare(strict_types=1);

use App\Messaging\Broker;
use App\Messaging\BrokerConfig;
use App\Messaging\ConfirmedPublisher;
use App\Messaging\ReceiptTask;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $orderId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
    if ($orderId === false || $orderId < 1 || count($argv) !== 2) {
        throw new InvalidArgumentException('Usage: php scripts/rabbitmq/producer.php ORDER_ID');
    }
    $task = ReceiptTask::forOrder($orderId);
    $db = require dirname(__DIR__, 2) . '/db.php';
    $statement = $db->prepare('SELECT 1 FROM orders WHERE id = ?');
    $statement->execute([$orderId]);
    if ($statement->fetchColumn() === false) {
        throw new DomainException('Order ID does not exist');
    }

    $config = new BrokerConfig();
    (new Broker($config))->using(
        static fn ($connection) => (new ConfirmedPublisher($connection->channel(), $config))->task($task)
    );
} catch (Throwable $error) {
    $detail = $error instanceof PDOException ? App\Messaging\Failure::detail($error) : $error->getMessage();
    fwrite(STDERR, $detail . PHP_EOL);
    exit(1);
}
