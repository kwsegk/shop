<?php
declare(strict_types=1);

namespace App\Service;

use App\Domain\User;
use App\Domain\UserRole;
use App\Http\HttpException;

final class AuthorizationService
{
    public function requireAdmin(User $user): void
    {
        if ($user->role !== UserRole::Admin) {
            throw HttpException::forbidden();
        }
    }
}
