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
    foreach ($routes as [$method, $path]) {
        $allowedMethods[$path][] = strtoupper($method);
    }

    $accessByRoute = [];
    // Phalcon matches routes in reverse registration order.
    foreach ($allowedMethods as $path => $methods) {
        $allow = implode(', ', array_unique($methods));
        $fallback = $app->map($path, function (string ...$params) use ($app, $allow): ResponseInterface {
            return $app->response->setStatusCode(405)
                ->setHeader('Allow', $allow)
                ->setJsonContent(['error' => 'HTTP-метод не поддерживается']);
        });
        $accessByRoute[$fallback->getRouteId()] = RouteAccess::Public;
    }

    foreach ($routes as $definition) {
        [$method, $path, $handler, $action] = $definition;
        $access = $definition[4] ?? throw new LogicException("Правило доступа отсутствует: $method $path");
        $route = $app->{$method}(
            $path,
            fn(string ...$params): ResponseInterface => $di->get($handler)->{$action}(...array_values($params)),
        );
        $accessByRoute[$route->getRouteId()] = $access;
    }

    $app->before(new AuthMiddleware($accessByRoute));
};
