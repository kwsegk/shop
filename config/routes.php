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
        ['get', '/products', CatalogHandler::class, 'products'],
        ['get', '/products/', CatalogHandler::class, 'products'],
        ['get', $product, ProductHandler::class, 'show'],
        ['put', $product . '/price', ProductHandler::class, 'changePrice', RouteAccess::Admin],
        ['put', $product . '/stock', ProductHandler::class, 'changeStock', RouteAccess::Admin],
        ['get', '/categories', CatalogHandler::class, 'categories'],
        ['get', '/categories/', CatalogHandler::class, 'categories'],
        ['post', '/orders', OrderHandler::class, 'placeOrder', RouteAccess::CsrfForSession],
        ['post', '/orders/', OrderHandler::class, 'placeOrder', RouteAccess::CsrfForSession],
        ['post', '/auth/register', AuthHandler::class, 'register'],
        ['post', '/auth/login', AuthHandler::class, 'login'],
        ['get', '/auth/me', AuthHandler::class, 'me'],
        ['post', '/auth/logout', AuthHandler::class, 'logout'],
    ];

    $allowedMethods = [];
    foreach ($routes as [$method, $path]) {
        $allowedMethods[$path][] = strtoupper($method);
    }

    // Phalcon matches routes in reverse registration order.
    foreach ($allowedMethods as $path => $methods) {
        $allow = implode(', ', array_unique($methods));
        $app->map($path, function (string ...$params) use ($app, $allow): ResponseInterface {
            return $app->response->setStatusCode(405)
                ->setHeader('Allow', $allow)
                ->setJsonContent(['error' => 'HTTP-метод не поддерживается']);
        });
    }

    $accessByRoute = [];
    foreach ($routes as $definition) {
        [$method, $path, $handler, $action] = $definition;
        $route = $app->{$method}(
            $path,
            fn(string ...$params): ResponseInterface => $di->get($handler)->{$action}(...array_values($params)),
        );
        if (isset($definition[4])) {
            $accessByRoute[$route->getRouteId()] = $definition[4];
        }
    }

    $app->before(new AuthMiddleware($accessByRoute));
};
