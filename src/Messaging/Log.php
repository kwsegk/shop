<?php
declare(strict_types=1);

namespace App\Messaging;

final class Log
{
    public static function write(string $event, array $context = []): void
    {
        fwrite(STDOUT, json_encode(['time' => gmdate(DATE_ATOM), 'event' => $event] + $context,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL);
    }
}
