<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Http\CategoriesHandler;
use App\Http\ErrorMapper;
use App\Http\OrderHandler;
use App\Http\ProductHandler;
use Phalcon\Di\FactoryDefault;
use Phalcon\Mvc\Micro;
use Phalcon\Mvc\Micro\Collection;

$di = new FactoryDefault();
$configureServices = require __DIR__ . '/../config/services.php';
$configureServices($di);

$app = new Micro($di);
$app->before(
    $di->get('authMiddleware')
);

$products = new Collection();
$products->setHandler(ProductHandler::class, true);
$products->get('/products', 'index');
$products->get('/products/', 'index');
$products->get('/products/{sku:[A-Z]+-[0-9]+}', 'show');
$products->put('/products/{sku:[A-Z]+-[0-9]+}/price', 'changePrice');
$products->put('/products/{sku:[A-Z]+-[0-9]+}/stock', 'changeStock');
$app->mount($products);

$categories = new Collection();
$categories->setHandler(CategoriesHandler::class, true);
$categories->get('/categories', 'index');
$categories->get('/categories/', 'index');
$app->mount($categories);

$orders = new Collection();
$orders->setHandler(OrderHandler::class, true);
$orders->post('/orders', 'placeOrder');
$orders->post('/orders/', 'placeOrder');
$app->mount($orders);

$auth = new Collection();
$auth->setHandler(
    AuthHandler::class,
    true
);
$auth->setPrefix('/auth');
$auth->post('/register', 'register');
$auth->post('/login', 'login');
$auth->get('/me', 'me');
$auth->post('/logout', 'logout');
$app->mount($auth);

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
