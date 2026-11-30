<?php
declare(strict_types=1);

use App\Messaging\Broker;
use App\Messaging\BrokerConfig;
use App\Messaging\ConfirmedPublisher;
use App\Messaging\Failure;
use App\Messaging\Log;
use App\Messaging\ReceiptTask;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $expected = $argv[1] ?? '';
    if (!ReceiptTask::validId($expected) || count($argv) > 3) {
        throw new InvalidArgumentException('Usage: php scripts/rabbitmq/replay.php MESSAGE_ID [CORRECTED_ORDER_ID]');
    }
    $config = new BrokerConfig();
    (new Broker($config))->using(static function ($connection) use ($config, $expected, $argv): void {
        $channel = $connection->channel();
        $message = $channel->basic_get($config->failedQueue, false);
        if ($message === null) {
            throw new RuntimeException('DLQ is empty');
        }
        $id = $message->get_properties()['message_id'] ?? '';
        if ($id !== $expected) {
            $head = ReceiptTask::validId($id) ? $id : 'unavailable';
            throw new RuntimeException("DLQ head message ID: $head. Message left in the queue.");
        }

        if (isset($argv[2])) {
            $orderId = filter_var($argv[2], FILTER_VALIDATE_INT);
            if ($orderId === false) {
                throw new InvalidArgumentException('Invalid corrected order ID');
            }
            $task = ReceiptTask::forOrder($orderId, $expected);
        } else {
            $task = ReceiptTask::decode($message->getBody());
            if ($task->messageId !== $expected) {
                throw new InvalidArgumentException('Message ID mismatch. Provide CORRECTED_ORDER_ID.');
            }
        }

        $db = require dirname(__DIR__, 2) . '/db.php';
        $statement = $db->prepare('SELECT 1 FROM order_items WHERE order_id = ? LIMIT 1');
        $statement->execute([$task->orderId]);
        if ($statement->fetchColumn() === false) {
            throw new DomainException('Order has no items or does not exist');
        }

        (new ConfirmedPublisher($connection->channel(), $config))->task($task);
        $message->ack();
        Log::write('dlq.replayed', $task->context());
    });
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof PDOException ? Failure::detail($error) : $error->getMessage()) . PHP_EOL);
    exit(1);
}
