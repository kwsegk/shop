<?php
declare(strict_types=1);

namespace App\Http;

enum RouteAccess
{
    case Admin;
    case CsrfForSession;
}
