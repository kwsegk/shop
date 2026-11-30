<?php
declare(strict_types=1);

namespace Tests;

use App\Messaging\Failure;
use App\Messaging\ReceiptTask;
use DomainException;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReceiptMessagingTest extends TestCase
{
    public function testCanonicalFormatAndCompatibilityWithQueuedMessages(): void
    {
        $task = ReceiptTask::forOrder(123);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $task->messageId);
        self::assertSame([
            'messageId' => $task->messageId,
            'type' => 'order.receipt.generate',
            'orderId' => 123,
            'occurredAt' => $task->occurredAt,
            'version' => 1,
        ], json_decode($task->encode(), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($task->encode(), ReceiptTask::decode($task->encode())->encode());
        $legacy = json_decode($task->encode(), true, flags: JSON_THROW_ON_ERROR);
        $legacy['attempt'] = 3;
        self::assertSame($task->encode(), ReceiptTask::decode(json_encode($legacy, JSON_THROW_ON_ERROR))->encode());
    }

    #[DataProvider('invalidPayloads')]
    public function testInvalidPayload(?array $fields, string $reason): void
    {
        $task = ReceiptTask::forOrder(1);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);
        ReceiptTask::decode($fields === null ? '{' : json_encode(
            $fields + json_decode($task->encode(), true, flags: JSON_THROW_ON_ERROR),
            JSON_THROW_ON_ERROR,
        ));
    }

    public static function invalidPayloads(): iterable
    {
        yield 'broken JSON' => [null, 'invalid_json'];
        yield 'unknown type' => [['type' => 'wrong'], 'unsupported_schema'];
        yield 'unknown version' => [['version' => 2], 'unsupported_schema'];
        yield 'string version' => [['version' => '1'], 'unsupported_schema'];
        yield 'missing ID' => [['messageId' => null], 'invalid_fields'];
        yield 'string order' => [['orderId' => '1'], 'invalid_fields'];
        yield 'invalid order' => [['orderId' => 0], 'invalid_fields'];
        yield 'nonexistent date' => [['occurredAt' => '2026-02-30T12:00:00Z'], 'invalid_timestamp'];
    }

    #[DataProvider('databaseFailures')]
    public function testClassifiesDatabaseFailures(string $state, int $code, Failure $expected): void
    {
        $error = new PDOException('private connection information');
        $error->errorInfo = [$state, $code, 'private connection information'];
        self::assertSame($expected, Failure::processing($error));
        self::assertSame("sqlstate_{$state}_$code", Failure::detail($error));
    }

    public static function databaseFailures(): iterable
    {
        yield ['HY000', 2002, Failure::Temporary];
        yield ['08006', 0, Failure::Temporary];
        yield ['40001', 1213, Failure::Temporary];
        yield ['HY000', 1205, Failure::Temporary];
        yield ['28000', 1045, Failure::Intervention];
        yield ['42S02', 1146, Failure::Intervention];
    }

    public function testMissingOrderRequiresIntervention(): void
    {
        $error = new DomainException('order_not_found');
        self::assertSame(Failure::Intervention, Failure::processing($error));
        self::assertSame('order_not_found', Failure::detail($error));
    }
}
