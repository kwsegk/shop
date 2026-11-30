<?php
declare(strict_types=1);

$password = getenv('DB_PASSWORD');
if ($password === false || $password === '') {
    throw new RuntimeException('Set DB_PASSWORD in the environment');
}

return [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'dbname' => getenv('DB_NAME') ?: 'shop_day5',
    'username' => getenv('DB_USER') ?: 'shop',
    'password' => $password,
    'charset' => 'utf8mb4',
];
