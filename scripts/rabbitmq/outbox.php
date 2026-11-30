<?php
declare(strict_types=1);

use App\Messaging\Broker;
use App\Messaging\BrokerConfig;
use App\Messaging\ConfirmedPublisher;
use App\Messaging\Daemon;
use App\Messaging\Log;
use App\Messaging\Outbox;
use PhpAmqpLib\Exception\AMQPTimeoutException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$daemon = new Daemon();
exit($daemon->run('outbox', static function () use ($daemon): void {
    $config = new BrokerConfig();
    $db = require dirname(__DIR__, 2) . '/db.php';
    $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $outbox = new Outbox($db);
    (new Broker($config))->using(static function ($connection) use ($config, $daemon, $outbox): void {
        $channel = $connection->channel();
        $publisher = new ConfirmedPublisher($channel, $config);
        while ($daemon->active()) {
            $task = $outbox->dispatchNext($publisher);
            $daemon->ready();
            if ($task !== null) {
                Log::write('outbox.dispatched', $task->context());
                continue;
            }

            try {
                $channel->wait(null, false, 1.0);
            } catch (AMQPTimeoutException $error) {
                if (!$channel->is_open()) {
                    throw $error;
                }
                // Keep pumping the connection while no rows are pending.
            }
        }
    });
}));
