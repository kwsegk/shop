<?php
declare(strict_types=1);

$password = getenv('DB_PASSWORD');

return [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'dbname' => getenv('DB_NAME') ?: 'shop_day5',
    'username' => getenv('DB_USER') ?: 'shop',
    'password' => $password === false ? 'secret' : $password,
    'charset' => 'utf8mb4',
];
