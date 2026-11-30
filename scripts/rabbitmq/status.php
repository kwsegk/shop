<?php
declare(strict_types=1);

use App\Messaging\BrokerConfig;
use App\Messaging\BrokerManagement;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $config = new BrokerConfig(admin: true);
    $management = new BrokerManagement($config);
    $vhost = rawurlencode($config->vhost);
    printf("%-28s %8s %8s %8s\n", 'Queue', 'Ready', 'Unacked', 'Consumers');
    foreach ([$config->workQueue, $config->failedQueue] as $name) {
        $queue = json_decode($management->request('GET', "/queues/$vhost/" . rawurlencode($name)), true, flags: JSON_THROW_ON_ERROR);
        printf("%-28s %8s %8s %8s\n", $name,
            $queue['messages_ready'] ?? 'n/a', $queue['messages_unacknowledged'] ?? 'n/a', $queue['consumers'] ?? 'n/a');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
