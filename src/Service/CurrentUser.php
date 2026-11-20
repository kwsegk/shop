<?php

namespace App\Service;

use App\Domain\User;
use App\Http\HttpException;
use App\Repository\UserRepository;
use Phalcon\Session\Manager;

final class CurrentUser
{
    public function __construct(
        private UserRepository $users,
        private Manager $session,
    ) {}

    public function requireUser(): User
    {
        $userId = $this->session->get('user_id');

        if (!is_int($userId) || $userId <= 0) {
            throw HttpException::unauthorized();
        }

        $user = $this->users->findById($userId);

        if ($user === null) {
            $this->session->remove('user_id');
            throw HttpException::unauthorized();
        }

        return $user;
    }

}