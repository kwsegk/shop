<?php
declare(strict_types=1);

namespace App\Domain;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        private string $passwordHash,
        public readonly UserRole $role = UserRole::User,
    ) {}

    public function verifyPassword(#[\SensitiveParameter] string $password): bool
    {
        return password_verify($password, $this->passwordHash);
    }
}
