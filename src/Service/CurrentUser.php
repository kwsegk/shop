<?php
declare(strict_types=1);

namespace App\Service;

use App\Domain\User;
use App\Http\HttpException;
use App\Repository\UserRepository;
use Phalcon\Session\ManagerInterface;

final class CurrentUser
{
    private ?User $user = null;

    public function __construct(
        private UserRepository $users,
        private ManagerInterface $session,
    ) {}

    public function requireUser(): User
    {
        $userId = $this->session->get('user_id');

        if (!is_int($userId) || $userId <= 0) {
            throw HttpException::unauthorized();
        }

        if ($this->user?->id === $userId) {
            return $this->user;
        }

        $user = $this->users->findById($userId);

        if ($user === null) {
            $this->session->remove('user_id');
            throw HttpException::unauthorized();
        }

        return $this->user = $user;
    }

}
