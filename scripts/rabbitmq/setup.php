<?php
declare(strict_types=1);

use App\Messaging\BrokerConfig;
use App\Messaging\BrokerSetup;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    (new BrokerSetup(new BrokerConfig(admin: true), new BrokerConfig()))->run();
    echo "RabbitMQ topology is ready.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
