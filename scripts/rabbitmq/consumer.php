<?php
declare(strict_types=1);

use App\Messaging\Broker;
use App\Messaging\BrokerConfig;
use App\Messaging\ConfirmedPublisher;
use App\Messaging\Daemon;
use App\Messaging\Log;
use App\Messaging\ReceiptGenerator;
use App\Messaging\ReceiptWorker;
use PhpAmqpLib\Exception\AMQPTimeoutException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$daemon = new Daemon();
exit($daemon->run('worker', static function () use ($daemon): void {
    $config = new BrokerConfig();
    (new Broker($config))->using(static function ($connection) use ($config, $daemon): void {
        $worker = new ReceiptWorker(
            new ReceiptGenerator(static fn (): PDO => require dirname(__DIR__, 2) . '/db.php'),
            new ConfirmedPublisher($connection->channel(), $config),
        );
        $channel = $connection->channel();
        $channel->basic_qos(0, $config->prefetch, false);
        $tag = $channel->basic_consume($config->workQueue, '', false, false, false, false,
            static function ($message) use ($daemon, $worker): void {
                // A stop signal must not interrupt the DB commit or publisher confirm.
                pcntl_sigprocmask(SIG_BLOCK, [SIGTERM, SIGINT], $oldMask);
                try {
                    if ($daemon->active()) {
                        $worker->handle($message);
                    }
                } finally {
                    pcntl_sigprocmask(SIG_SETMASK, $oldMask);
                }
            });
        Log::write('worker.started', ['queue' => $config->workQueue, 'prefetch' => $config->prefetch]);

        while ($daemon->active() && $channel->is_consuming()) {
            $daemon->ready();
            try {
                $channel->wait(null, false, 1.0);
            } catch (AMQPTimeoutException $error) {
                if (!$channel->is_open()) {
                    throw $error;
                }
            }
        }
        if ($daemon->active()) {
            throw new RuntimeException('Broker cancelled consumer');
        }
        if ($channel->is_consuming()) {
            $channel->basic_cancel($tag);
        }
    });
}));
