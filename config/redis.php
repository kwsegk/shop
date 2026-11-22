<?php
declare(strict_types=1);

return [
    'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('REDIS_PORT') ?: 6379),
    'connectTimeout' => 0.2,
    'readTimeout' => 0.2,
];
