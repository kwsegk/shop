<?php
declare(strict_types=1);

namespace App\Messaging;

use DomainException;
use PDOException;
use RuntimeException;
use Throwable;

enum Failure: string
{
    case Invalid = 'invalid_message';
    case Temporary = 'temporary';
    case Intervention = 'intervention';

    public static function processing(Throwable $error): self
    {
        if ($error instanceof PDOException) {
            $state = (string) ($error->errorInfo[0] ?? $error->getCode());
            $code = (int) ($error->errorInfo[1] ?? $error->getCode());
            if (str_starts_with($state, '08') || $state === '40001'
                || in_array($code, [1040, 1053, 1158, 1159, 1160, 1161, 1205, 1213, 2002, 2003, 2006, 2013], true)) {
                return self::Temporary;
            }
        }

        return self::Intervention;
    }

    public static function detail(Throwable $error): string
    {
        if ($error instanceof DomainException && in_array($error->getMessage(), ['order_not_found', 'order_has_no_items'], true)) {
            return $error->getMessage();
        }
        if ($error instanceof PDOException) {
            $state = (string) ($error->errorInfo[0] ?? '');
            $code = (int) ($error->errorInfo[1] ?? $error->getCode());
            return preg_match('/\A[A-Z0-9]{5}\z/', $state) === 1 ? "sqlstate_{$state}_{$code}" : "database_$code";
        }
        if ($error instanceof RuntimeException
            && in_array($error->getMessage(), ['confirm_timeout', 'missing_confirm', 'broker_nack', 'unroutable'], true)) {
            return $error->getMessage();
        }
        return $error::class;
    }
}
