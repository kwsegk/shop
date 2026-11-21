<?php
declare(strict_types=1);

namespace App\Http;

enum RouteAccess
{
    case Public;
    case Authenticated;
    case Admin;
    case Csrf;
    case CsrfForSession;
}
