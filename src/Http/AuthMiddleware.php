<?php
declare(strict_types=1);

namespace App\Http;

use Phalcon\Mvc\Micro;
use Phalcon\Mvc\Micro\MiddlewareInterface;

final class AuthMiddleware implements MiddlewareInterface
{
    /** @param array<string, RouteAccess> $accessByRoute */
    public function __construct(private readonly array $accessByRoute) {}

    public function call(Micro $app): bool
    {
        $routeId = $app->getRouter()->getMatchedRoute()?->getRouteId();
        $access = $this->accessByRoute[$routeId] ?? null;

        if ($access === RouteAccess::Admin) {
            $user = $app->getSharedService('currentUser')->requireUser();
            $app->getSharedService('authorization')->requireAdmin($user);
            $app->getSharedService('csrf')->requireForSession();
        } elseif ($access === RouteAccess::CsrfForSession && isset($_COOKIE[session_name()])) {
            $app->getSharedService('csrf')->requireForSession();
        }

        return true;
    }
}
