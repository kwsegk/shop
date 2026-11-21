<?php
declare(strict_types=1);

use App\Http\AuthHandler;
use App\Http\AuthMiddleware;
use App\Http\CatalogHandler;
use App\Http\OrderHandler;
use App\Http\ProductHandler;
use App\Http\RouteAccess;

use Phalcon\Di\DiInterface;
use Phalcon\Http\ResponseInterface;
use Phalcon\Mvc\Micro;

return static function (Micro $app, DiInterface $di): void {

    $product = '/products/{sku:[A-Z]+-[0-9]+}';

    $accessByRoute = [];

    $allowedMethods = [
        '/products'           => 'GET',
        '/products/'          => 'GET',
        $product              => 'GET',
        $product . '/price'   => 'PUT',
        $product . '/stock'   => 'PUT',
        '/categories'         => 'GET',
        '/categories/'        => 'GET',
        '/orders'             => 'POST',
        '/orders/'            => 'POST',
        '/auth/csrf'          => 'GET',
        '/auth/register'      => 'POST',
        '/auth/login'         => 'POST',
        '/auth/me'            => 'GET',
        '/auth/logout'        => 'POST',
    ];

    foreach ($allowedMethods as $path => $allow) {

        $route = $app->map(
            $path,
            function (string ...$params) use ($app, $allow): ResponseInterface {

                $response = $app->response;

                $response->setStatusCode(405);

                $response->setHeader('Allow', $allow);

                $response->setJsonContent([
                    'error' => 'HTTP-метод не поддерживается'
                ]);

                return $response;
            }
        );

        $accessByRoute[$route->getRouteId()] = RouteAccess::Public;
    }

    $route = $app->get('/products', function () use ($di) {

        $handler = $di->get(CatalogHandler::class);

        return $handler->products();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->get('/products/', function () use ($di) {

        $handler = $di->get(CatalogHandler::class);

        return $handler->products();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->get($product, function (string $sku) use ($di) {

        $handler = $di->get(ProductHandler::class);

        return $handler->show($sku);
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->put($product . '/price', function (string $sku) use ($di) {

        $handler = $di->get(ProductHandler::class);

        return $handler->changePrice($sku);
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Admin;

    $route = $app->put($product . '/stock', function (string $sku) use ($di) {

        $handler = $di->get(ProductHandler::class);

        return $handler->changeStock($sku);
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Admin;

    $route = $app->get('/categories', function () use ($di) {

        $handler = $di->get(CatalogHandler::class);

        return $handler->categories();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->get('/categories/', function () use ($di) {

        $handler = $di->get(CatalogHandler::class);

        return $handler->categories();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->post('/orders', function () use ($di) {

        $handler = $di->get(OrderHandler::class);

        return $handler->placeOrder();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::CsrfForSession;

    $route = $app->post('/orders/', function () use ($di) {

        $handler = $di->get(OrderHandler::class);

        return $handler->placeOrder();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::CsrfForSession;

    $route = $app->get('/auth/csrf', function () use ($di) {

        $handler = $di->get(AuthHandler::class);

        return $handler->csrfToken();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Public;

    $route = $app->post('/auth/register', function () use ($di) {

        $handler = $di->get(AuthHandler::class);

        return $handler->register();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::CsrfForSession;

    $route = $app->post('/auth/login', function () use ($di) {

        $handler = $di->get(AuthHandler::class);

        return $handler->login();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Csrf;

    $route = $app->get('/auth/me', function () use ($di) {

        $handler = $di->get(AuthHandler::class);

        return $handler->me();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::Authenticated;

    $route = $app->post('/auth/logout', function () use ($di) {

        $handler = $di->get(AuthHandler::class);

        return $handler->logout();
    });

    $accessByRoute[$route->getRouteId()] = RouteAccess::CsrfForSession;

    $middleware = new AuthMiddleware($accessByRoute);

    $app->before($middleware);
};
