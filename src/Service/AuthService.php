<?php
declare(strict_types=1);

namespace App\Service;


use App\Domain\User;
use App\Repository\UserRepository;
use DomainException;
use InvalidArgumentException;
use PDOException;
use PharIo\Manifest\InvalidEmailException;

final class AuthService
{
    public function __construct(
        private UserRepository $users,
    ){}

    public function register(
        string $email,
        string $password
    ): User
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Некорректный email');
        }

        if (strlen($password) < 12) {
            throw new InvalidArgumentException('Пароль должен содержать минимум 12 байт');
        }

        $hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        try {
            return $this->users->create(
                $email,
                $hash
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new DomainException(
                    'Не удалось зарегистрировать пользователя',
                    0,
                    $e
                );
            }

            throw $e;
        }

    }

    public function login(
        string $email,
        string $password
    ): User{
        $email = strtolower(trim($email));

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