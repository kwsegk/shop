<?php
declare(strict_types=1);

namespace App\Messaging;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use RuntimeException;
use Throwable;

final class ConfirmedPublisher
{
    private bool $acked = false;
    private ?string $failure = null;

    public function __construct(private readonly AMQPChannel $channel, private readonly BrokerConfig $config)
    {
        $channel->set_ack_handler(function (): void { $this->acked = true; });
        $channel->set_nack_handler(function (): void { $this->failure = 'broker_nack'; });
        $channel->set_return_listener(function (): void { $this->failure = 'unroutable'; });
        $channel->confirm_select();
    }

    public function task(ReceiptTask $task): void
    {
        $this->publish($task->encode(), $task->messageId, $this->config->workQueue);
    }

    public function failed(string $body, string $messageId, array $diagnostics): void
    {
        $this->publish($body, $messageId, $this->config->failedQueue, $diagnostics);
    }

    public function publish(string $body, string $messageId, string $queue, array $headers = []): void
    {
        $this->acked = false;
        $this->failure = null;
        $message = new AMQPMessage($body, [
            'message_id' => $messageId,
            'content_type' => 'application/json',
            'delivery_mode' => 2,
            'application_headers' => new AMQPTable($headers),
        ]);
        $context = ['messageId' => $messageId, 'queue' => $queue];
        try {
            $this->channel->basic_publish($message, '', $queue, true);
            try {
                $this->channel->wait_for_pending_acks_returns(5.0);
            } catch (AMQPTimeoutException $error) {
                throw new RuntimeException('confirm_timeout', previous: $error);
            }
            if (!$this->acked || $this->failure !== null) {
                throw new RuntimeException($this->failure ?? 'missing_confirm');
            }
        } catch (Throwable $error) {
            Log::write('broker.publish_failed', $context + ['error' => Failure::detail($error)]);
            throw $error;
        }

        Log::write('broker.published', $context);
    }
}
