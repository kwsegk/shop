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

    $routes = [
        ['get', '/products', CatalogHandler::class, 'products', RouteAccess::Public],
        ['get', '/products/', CatalogHandler::class, 'products', RouteAccess::Public],

        ['get', $product, ProductHandler::class, 'show', RouteAccess::Public],
        ['put', $product . '/price', ProductHandler::class, 'changePrice', RouteAccess::Admin],
        ['put', $product . '/stock', ProductHandler::class, 'changeStock', RouteAccess::Admin],

        ['get', '/categories', CatalogHandler::class, 'categories', RouteAccess::Public],
        ['get', '/categories/', CatalogHandler::class, 'categories', RouteAccess::Public],

        ['post', '/orders', OrderHandler::class, 'placeOrder', RouteAccess::CsrfForSession],
        ['post', '/orders/', OrderHandler::class, 'placeOrder', RouteAccess::CsrfForSession],

        ['get', '/auth/csrf', AuthHandler::class, 'csrfToken', RouteAccess::Public],
        ['post', '/auth/register', AuthHandler::class, 'register', RouteAccess::CsrfForSession],
        ['post', '/auth/login', AuthHandler::class, 'login', RouteAccess::Csrf],
        ['get', '/auth/me', AuthHandler::class, 'me', RouteAccess::Authenticated],
        ['post', '/auth/logout', AuthHandler::class, 'logout', RouteAccess::CsrfForSession],
    ];

    $allowedMethods = [];

    foreach ($routes as $definition) {

        $method = $definition[0];
        $path = $definition[1];

        $allowedMethods[$path][] = strtoupper($method);
    }

    $accessByRoute = [];

    foreach ($allowedMethods as $path => $methods) {

        $allow = implode(', ', array_unique($methods));

        $fallbackHandler = function (string ...$params) use ($app, $allow): ResponseInterface {

            $response = $app->response;

            $response->setStatusCode(405);
            $response->setHeader('Allow', $allow);
            $response->setJsonContent([
                'error' => 'HTTP-метод не поддерживается'
            ]);

            return $response;
        };

        $route = $app->map($path, $fallbackHandler);

        $routeId = $route->getRouteId();

        $accessByRoute[$routeId] = RouteAccess::Public;
    }

    foreach ($routes as $definition) {

        $method = $definition[0];
        $path = $definition[1];
        $handlerClass = $definition[2];
        $handlerMethod = $definition[3];

        $access = $definition[4]
            ?? throw new LogicException(
                "Правило доступа отсутствует: $method $path"
            );

        $callback = function (string ...$params) use (
            $di,
            $handlerClass,
            $handlerMethod
        ): ResponseInterface {

            $handler = $di->get($handlerClass);

            return $handler->{$handlerMethod}(
                ...array_values($params)
            );
        };

        $route = $app->{$method}($path, $callback);

        $routeId = $route->getRouteId();

        $accessByRoute[$routeId] = $access;
    }


    // 5. Подключаем проверки доступа

    $middleware = new AuthMiddleware($accessByRoute);

    $app->before($middleware);
};
