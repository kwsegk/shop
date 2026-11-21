<?php
declare(strict_types=1);

namespace Tests;

use App\Http\ClientConnection;
use App\Http\HttpException;
use PHPUnit\Framework\TestCase;

final class ClientConnectionTest extends TestCase
{
    public function testUntrustedPeerCannotSetRateLimitAddressOrScheme(): void
    {
        $client = ClientConnection::fromServer([
            'REMOTE_ADDR' => '192.0.2.1',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.2',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ], '192.0.2.3');

        self::assertSame('192.0.2.1', $client->ip);
        self::assertFalse($client->https);
    }

    public function testTrustedProxySuppliesClientAddressAndHttps(): void
    {
        $client = ClientConnection::fromServer([
            'REMOTE_ADDR' => '2001:0db8::1',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.2',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ], '192.0.2.3, 2001:db8::1');

        self::assertSame('192.0.2.2', $client->ip);
        self::assertTrue($client->https);
    }

    public function testDirectHttpsUsesServerMetadata(): void
    {
        $client = ClientConnection::fromServer(['REMOTE_ADDR' => '192.0.2.1', 'HTTPS' => 'on'], '');
        self::assertTrue($client->https);
    }

    public function testTrustedProxyMustProvideSingleClientAddress(): void
    {
        $this->expectException(HttpException::class);
        ClientConnection::fromServer([
            'REMOTE_ADDR' => '192.0.2.1',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.2, 192.0.2.3',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ], '192.0.2.1');
    }
}
