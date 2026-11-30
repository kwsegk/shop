<?php
declare(strict_types=1);

namespace App\Messaging;

use RuntimeException;

final readonly class BrokerSetup
{
    public function __construct(private BrokerConfig $admin, private BrokerConfig $runtime) {}

    public function run(): void
    {
        if ($this->admin->user === $this->runtime->user || $this->admin->password === $this->runtime->password
            || $this->runtime->user === 'guest'
            || $this->admin->user === 'guest') {
            throw new RuntimeException('Use distinct RabbitMQ credentials and a dedicated runtime user');
        }

        $management = new BrokerManagement($this->admin);
        $vhost = rawurlencode($this->runtime->vhost);
        $user = rawurlencode($this->runtime->user);
        $management->request('PUT', "/vhosts/$vhost", []);
        $management->request('PUT', "/users/$user", ['password' => $this->runtime->password, 'tags' => []]);
        $management->request('PUT', "/permissions/$vhost/$user", [
            'configure' => '^$',
            'read' => self::names($this->runtime->workQueue, $this->runtime->failedQueue),
            'write' => '^amq\.default$',
        ]);
        // Administrators can manage the vhost via HTTP but still need AMQP permissions.
        $management->request('PUT', "/permissions/$vhost/" . rawurlencode($this->admin->user), [
            'configure' => '.*', 'read' => '.*', 'write' => '.*',
        ]);
        (new Broker($this->admin))->using(fn ($connection) => Topology::declare($connection->channel(), $this->admin));
    }

    private static function names(string ...$names): string
    {
        return '^(' . implode('|', array_map(static fn (string $name): string => preg_quote($name), $names)) . ')$';
    }
}
