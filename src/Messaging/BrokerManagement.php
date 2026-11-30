<?php
declare(strict_types=1);

namespace App\Messaging;

use RuntimeException;

final readonly class BrokerManagement
{
    public function __construct(private BrokerConfig $admin) {}

    public function request(string $method, string $path, ?array $body = null): string
    {
        $url = rtrim(getenv('RABBITMQ_MANAGEMENT_URL') ?: 'http://' . $this->admin->host . ':15672', '/') . '/api' . $path;
        $auth = base64_encode($this->admin->user . ':' . $this->admin->password);
        $options = [
            'method' => $method,
            'header' => ["Authorization: Basic $auth", 'Content-Type: application/json'],
            'timeout' => 5,
            'ignore_errors' => true,
            'follow_location' => 0,
        ];
        if ($body !== null) {
            $options['content'] = json_encode((object) $body, JSON_THROW_ON_ERROR);
        }
        $context = stream_context_create(['http' => $options]);
        $response = @file_get_contents($url, false, $context);
        $status = http_get_last_response_headers()[0] ?? '';
        if ($response === false || preg_match('/^HTTP\/\S+ 2\d\d\b/', $status) !== 1) {
            throw new RuntimeException("RabbitMQ management request $path failed: " . ($status ?: 'unavailable'));
        }

        return $response;
    }
}
