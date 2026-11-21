<?php
declare(strict_types=1);

namespace App\Service;


use App\Domain\User;
use App\Repository\UserRepository;
use DomainException;
use InvalidArgumentException;

final class AuthService
{
    public function __construct(
        private UserRepository $users,
    ){}

    public function register(
        string $email,
        #[\SensitiveParameter] string $password
    ): User
    {
        $email = strtolower(trim($email));

        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Некорректный email');
        }

        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new InvalidArgumentException('Пароль должен содержать от 12 до 72 байт, без нулевых байтов');
        }

        $hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        return $this->users->create($email, $hash);
    }

    public function login(
        string $email,
        #[\SensitiveParameter] string $password
    ): User{
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || str_contains($password, "\0")) {
            throw new DomainException('Неверный email или пароль');
        }

        $user = $this->users->findByEmail($email);

        if(
            $user === null ||
            !$user->verifyPassword($password)
        ) {
            throw new DomainException(
                'Неверный email или пароль'
            );
        }

        return $user;
    }
}
