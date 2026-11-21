<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Http\ErrorMapper;
use Phalcon\Di\FactoryDefault;
use Phalcon\Mvc\Micro;

$di = new FactoryDefault();
$configureServices = require __DIR__ . '/../config/services.php';
$configureServices($di);

$app = new Micro($di);
$configureRoutes = require __DIR__ . '/../config/routes.php';
$configureRoutes($app, $di);

$app->notFound(function () use ($app) {
    $app->response->setStatusCode(404);
    return $app->response->setJsonContent(['error' => 'Нет такого маршрута']);
});

$app->error(function (Throwable $e) use ($app) {
    [$status, $body] = ErrorMapper::map($e);
    if ($status >= 500) {
        error_log((string) $e);
    }
    $app->response->setStatusCode($status);
    $app->response->setJsonContent($body);
    $app->response->send();
    return false;
});

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$app->handle(is_string($path) && $path !== '' ? $path : '/');
