<?php
declare(strict_types=1);

namespace App\Messaging;

use App\Database\PdoTransactionManager;
use PDO;

final class Outbox
{
    public function __construct(private readonly PDO $db) {}

    public function add(ReceiptTask $task): void
    {
        $this->db->prepare('INSERT INTO order_outbox (message_id, order_id, payload) VALUES (?, ?, ?)')
            ->execute([$task->messageId, $task->orderId, $task->encode()]);
    }

    public function dispatchNext(ConfirmedPublisher $publisher): ?ReceiptTask
    {
        return (new PdoTransactionManager($this->db))->transactional(function () use ($publisher): ?ReceiptTask {
            $row = $this->db->query('SELECT id, payload FROM order_outbox
                WHERE published_at IS NULL ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED')->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                return null;
            }

            $task = ReceiptTask::decode($row['payload']);
            try {
                $publisher->task($task);
            } catch (\Throwable $error) {
                Log::write('outbox.publish_failed', $task->context() + ['error' => $error::class]);
                throw $error;
            }

            $this->db->prepare('UPDATE order_outbox SET published_at = UTC_TIMESTAMP(6) WHERE id = ?')
                ->execute([$row['id']]);
            return $task;
        });
    }
}
