<?php
declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $what): self
    {
        return new self(404, "$what не найден");
    }

    public static function unauthorized(): self
    {
        return new self(401, 'Нужна авторизация');
    }

    public static function forbidden(): self
    {
        return new self(403, 'Недостаточно прав');
    }

    public static function validation(array $details): self
    {
        return new self(422, 'Данные не прошли проверку', $details);
    }
}
