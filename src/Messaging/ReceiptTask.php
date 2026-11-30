<?php
declare(strict_types=1);

namespace App\Messaging;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

final readonly class ReceiptTask
{
    public const string TYPE = 'order.receipt.generate';
    public const int VERSION = 1;

    private function __construct(
        public string $messageId,
        public int $orderId,
        public string $occurredAt,
    ) {}

    public static function newId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/', $id) === 1;
    }

    public static function forOrder(int $orderId, ?string $messageId = null): self
    {
        if ($orderId < 1 || $orderId > 4294967295 || ($messageId !== null && !self::validId($messageId))) {
            throw new InvalidArgumentException('Invalid order or message ID');
        }

        return new self(
            $messageId ?? self::newId(),
            $orderId,
            (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'),
        );
    }

    public static function decode(string $body): self
    {
        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('invalid_json', previous: $error);
        }

        if (!is_array($data) || ($data['type'] ?? null) !== self::TYPE || ($data['version'] ?? null) !== self::VERSION) {
            throw new InvalidArgumentException('unsupported_schema');
        }
        $orderId = $data['orderId'] ?? null;
        $date = $data['occurredAt'] ?? null;
        if (!self::validId($data['messageId'] ?? null) || !is_int($orderId) || $orderId < 1 || $orderId > 4294967295
            || !is_string($date)
            || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $date) !== 1) {
            throw new InvalidArgumentException('invalid_fields');
        }

        $format = 'Y-m-d\TH:i:s\Z';
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $date, new DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format($format) !== $date) {
            throw new InvalidArgumentException('invalid_timestamp');
        }

        return new self($data['messageId'], $orderId, $date);
    }

    public function encode(): string
    {
        return json_encode([
            'messageId' => $this->messageId,
            'type' => self::TYPE,
            'orderId' => $this->orderId,
            'occurredAt' => $this->occurredAt,
            'version' => self::VERSION,
        ], JSON_THROW_ON_ERROR);
    }

    public function context(): array
    {
        return ['messageId' => $this->messageId, 'orderId' => $this->orderId];
    }
}
