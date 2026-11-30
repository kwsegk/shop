<?php
declare(strict_types=1);

use App\Messaging\Broker;
use App\Messaging\BrokerConfig;
use App\Messaging\ConfirmedPublisher;
use App\Messaging\ReceiptTask;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;

require dirname(__DIR__) . '/vendor/autoload.php';

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function delivery(AMQPChannel $channel, string $queue): AMQPMessage
{
    $deadline = microtime(true) + 15;
    do {
        $message = $channel->basic_get($queue);
        if ($message !== null) {
            return $message;
        }
        usleep(100_000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException("No message from $queue");
}

function fixture(PDO $db): int
{
    $db->exec("INSERT INTO orders (total_amount, currency) VALUES (1250, 'BYN')");
    $id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO order_items (order_id, product_id, sku, qty, price_amount)
        SELECT ?, id, sku, 2, 750 FROM products WHERE sku = 'MUG-01'")->execute([$id]);
    return $id;
}

function routes(BrokerConfig $config): void
{
    (new Broker($config))->using(static function ($connection) use ($config): void {
        $channel = $connection->channel();
        $publisher = new ConfirmedPublisher($connection->channel(), $config);
        $task = ReceiptTask::forOrder(1);
        $publisher->task($task);
        $first = delivery($channel, $config->workQueue);
        ensure($first->getBody() === $task->encode() && $first->get('delivery_mode') === 2, 'Work routing or persistence failed');
        $first->ack();
        ensure($channel->basic_get($config->workQueue) === null, 'ACK did not remove message');

        try {
            $publisher->publish($task->encode(), $task->messageId, ReceiptTask::newId());
            throw new LogicException('Unroutable publish reported as successful');
        } catch (RuntimeException $error) {
            ensure($error->getMessage() === 'unroutable', 'Expected mandatory return');
        }

        $publisher->task($task);
        delivery($channel, $config->workQueue)->reject(false);
        $failed = delivery($channel, $config->failedQueue);
        $headers = $failed->get('application_headers')->getNativeData();
        ensure($failed->getBody() === $task->encode() && isset($headers['x-death']), 'Rejected delivery did not reach DLQ');
        $failed->ack();

        $publisher->task($task);
        $unacked = delivery($channel, $config->workQueue);
        ensure(!$unacked->isRedelivered(), 'First delivery already marked redelivered');
        $channel->close();
        $channel = $connection->channel();
        $redelivery = delivery($channel, $config->workQueue);
        ensure($redelivery->getBody() === $task->encode() && $redelivery->isRedelivered(), 'Unacked message did not redeliver');
        $redelivery->ack();
    });
}

$mode = $argv[1] ?? '';
$config = new BrokerConfig(admin: $mode === 'routes' || $mode === 'queues');
ensure(str_starts_with($config->vhost, '/shop_test_'), 'Use an isolated /shop_test_* vhost');
if ($mode === 'routes') {
    routes($config);
    echo "Publisher confirms, ACK, reject DLX and redelivery passed.\n";
    exit;
}
if ($mode === 'queues') {
    (new Broker($config))->using(static function ($connection) use ($config): void {
        $channel = $connection->channel();
        [, $ready, $consumers] = $channel->queue_declare($config->workQueue, true);
        ensure($ready === 0 && $consumers === 0, 'Initial work queue must be empty and have no consumers');
        [, $ready] = $channel->queue_declare($config->failedQueue, true);
        ensure($ready === 0, 'Initial failed queue must be empty');
    });
    exit;
}
ensure(str_starts_with((string) getenv('DB_NAME'), 'shop_test_'), 'Use an isolated shop_test_* database');

$orderId = (int) ($argv[2] ?? 0);
switch ($mode) {
    case 'verify-environment':
        ensure($config->prefetch === 1, 'Integration tests require prefetch 1');
        break;

    case 'fixture':
        echo fixture(require dirname(__DIR__) . '/db.php') . PHP_EOL;
        break;

    case 'send':
    case 'send-one':
    case 'invalid':
        $task = ReceiptTask::forOrder(max(1, $orderId));
        (new Broker($config))->using(static function ($connection) use ($config, $task, $mode): void {
            $publisher = new ConfirmedPublisher($connection->channel(), $config);
            if ($mode === 'invalid') {
                $publisher->publish('{', $task->messageId, $config->workQueue);
                return;
            }

            $publisher->task($task);
            if ($mode === 'send') {
                $publisher->task($task);
            }
        });
        echo $task->messageId . PHP_EOL;
        break;

    case 'assert-failed':
        (new Broker($config))->using(static function ($connection) use ($config, $argv): void {
            $channel = $connection->channel();
            $message = delivery($channel, $config->failedQueue);
            $headers = $message->get('application_headers')->getNativeData();
            ensure($message->get('message_id') === $argv[2], 'Wrong failed message');
            ensure($headers['failure-type'] === $argv[3] && preg_match('~' . $argv[4] . '~D', $headers['failure-detail']) === 1, 'Incorrect DLQ diagnostics');
            $message->nack(true);
        });
        break;

    case 'receipt':
        $db = require dirname(__DIR__) . '/db.php';
        $query = $db->prepare('SELECT document FROM order_receipts WHERE order_id = ?');
        $query->execute([$orderId]);
        $receipts = $query->fetchAll(PDO::FETCH_COLUMN);
        ensure(count($receipts) === 1, "Expected one receipt for order $orderId");
        $receipt = json_decode($receipts[0], true, flags: JSON_THROW_ON_ERROR);
        ensure($receipt['orderId'] === $orderId && $receipt['items'] !== []
            && $receipt['subtotalAmount'] - $receipt['discountAmount'] === $receipt['totalAmount'], 'Incorrect receipt data');
        break;

    case 'outbox':
        $db = require dirname(__DIR__) . '/db.php';
        $query = $db->prepare('SELECT payload, published_at FROM order_outbox WHERE order_id = ?');
        $query->execute([$orderId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        ensure($row !== false && ReceiptTask::decode($row['payload'])->orderId === $orderId, 'Order event did not persist');
        ensure(($row['published_at'] === null) === ($argv[3] === 'pending'), 'Unexpected outbox publication state');
        break;

    case 'lock':
        $db = require dirname(__DIR__) . '/db.php';
        $db->beginTransaction();
        $db->prepare('SELECT id FROM orders WHERE id = ? FOR UPDATE')->execute([$orderId]);
        $file = "/tmp/shop-test-lock-$orderId";
        touch($file);
        try {
            $deadline = microtime(true) + 20;
            while (is_file($file) && microtime(true) < $deadline) {
                usleep(50_000);
                clearstatcache();
            }
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            $db->rollBack();
        }
        break;

    default:
        throw new InvalidArgumentException('Unknown integration test command');
}
