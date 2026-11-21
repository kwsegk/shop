<?php
declare(strict_types=1);

namespace App\Http;

use InvalidArgumentException;

final readonly class ClientConnection
{
    private function __construct(public string $ip, public bool $https) {}

    /** @param array<string, mixed> $server */
    public static function fromServer(array $server, string $trustedProxies): self
    {
        $peer = self::normalizeIp($server['REMOTE_ADDR'] ?? null)
            ?? throw new HttpException(400, 'Некорректный адрес подключения');
        $trusted = [];
        foreach (explode(',', $trustedProxies) as $address) {
            $address = trim($address);
            if ($address !== '') {
                $trusted[] = self::normalizeIp($address)
                    ?? throw new InvalidArgumentException('TRUSTED_PROXIES должен содержать IP-адреса');
            }
        }

        if (!in_array($peer, $trusted, true)) {
            $https = strtolower((string) ($server['HTTPS'] ?? ''));
            return new self($peer, $https === 'on' || $https === '1');
        }

        // The trusted ingress must replace forwarded headers with single values.
        $ip = self::normalizeIp($server['HTTP_X_FORWARDED_FOR'] ?? null);
        $scheme = $server['HTTP_X_FORWARDED_PROTO'] ?? null;
        if ($ip === null || !in_array($scheme, ['http', 'https'], true)) {
            throw new HttpException(400, 'Некорректные заголовки доверенного прокси');
        }

        return new self($ip, $scheme === 'https');
    }

    private static function normalizeIp(mixed $value): ?string
    {
        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return inet_ntop(inet_pton($value));
    }
}
