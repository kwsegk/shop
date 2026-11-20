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

$app->post('/auth/login', function () use ($app) {
    $body = \App\Http\JsonBody::read($app->request);

    $email = $body['email'] ?? null;
    $password = $body['password'] ?? null;

    if (
        !is_string($email) ||
        !is_string($password)
    ) {
        throw HttpException::validation([
            'credentials' => 'Нужны email и password',
        ]);
    }

    try {
        $user = $app->getDI()
            ->get('authService')
            ->login($email, $password);
    } catch (DomainException $e) {
        throw new HttpException(
            'Неверный email или пароль',
            401,
            []
        );
    }

    $session = $app->getDI()->get('session');

    $session->regenerateId(true);
    $session->set('user_id', $user->id);

    return $app->response->setJsonContent([
        'message' => 'Вход выполнен',
        'user' => [
            'id' => $user->id,
            'email' => $user->email,
        ],
    ]);
});

$app->get('/auth/me', function () use ($app) {
    $di = $app->getDI();

    $session = $di->get('session');

    $userId = $session->get('user_id');

    if (!is_int($userId) || $userId <= 0) {
        throw HttpException::unauthorized();
    }

    $user = $di->get('users')->findById($userId);

    if ($user === null) {
        $session->remove('user_id');
        throw HttpException::unauthorized();
    }

    return $app->response->setJsonContent([
        'id' => $user->id,
        'email' => $user->email,
    ]);
});

$app->post('/auth/logout', function () use ($app) {
    $session = $app->getDI()->get('session');

    $session->destroy();

    return $app->response->setJsonContent([
        'message' => 'Вы вышли из аккаунта',
    ]);
});

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$app->handle(is_string($path) && $path !== '' ? $path : '/');
