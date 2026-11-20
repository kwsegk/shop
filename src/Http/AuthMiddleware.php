<?php
declare(strict_types=1);

namespace App\Http;

use App\Service\CurrentUser;
use Phalcon\Mvc\Micro;

final class AuthMiddleware
{
    public function __construct(
        private CurrentUser $currentUser
    ) {}

    public function __invoke(Micro $app): bool
    {
        $path = parse_url(
            $app->request->getURI(),
            PHP_URL_PATH
        );

        $method = $app->request->getMethod();

        if ($method !== 'GET' || $path !== '/auth/me') {
            return true;
        }

        $this->currentUser->requireUser();

        return true;
    }
}