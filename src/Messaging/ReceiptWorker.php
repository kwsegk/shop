<?php
declare(strict_types=1);

namespace App\Messaging;

use InvalidArgumentException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

final readonly class ReceiptWorker
{
    public function __construct(
        private ReceiptGenerator $generator,
        private ConfirmedPublisher $publisher,
    ) {}

    public function handle(AMQPMessage $message): void
    {
        $propertyId = $message->get_properties()['message_id'] ?? null;
        $messageId = ReceiptTask::validId($propertyId) ? $propertyId : ReceiptTask::newId();
        $delivery = ['redelivered' => $message->isRedelivered()];

        try {
            $task = ReceiptTask::decode($message->getBody());
            if ($propertyId !== null && $propertyId !== $task->messageId) {
                throw new InvalidArgumentException('message_id_mismatch');
            }
        } catch (InvalidArgumentException $error) {
            Log::write('worker.received', ['messageId' => $messageId] + $delivery);
            $this->deadLetter($message, ['messageId' => $messageId],
                Failure::Invalid, $error->getMessage());
            return;
        }

        Log::write('worker.received', ['messageId' => $task->messageId] + $delivery);
        $context = $task->context();
        try {
            $created = $this->generator->generate($task);
        } catch (Throwable $error) {
            $this->deadLetter($message, $context, Failure::processing($error), Failure::detail($error));
            return;
        }

        $message->ack();
        Log::write('worker.ack', $context + ['receiptCreated' => $created]);
    }

    private function deadLetter(AMQPMessage $message, array $context, Failure $failure, string $detail): void
    {
        $this->publisher->failed($message->getBody(), $context['messageId'], [
            'failure-type' => $failure->value,
            'failure-detail' => $detail,
        ]);
        $message->ack();
        Log::write('worker.dlq', $context + ['error' => $failure->value, 'detail' => $detail]);
    }
}
