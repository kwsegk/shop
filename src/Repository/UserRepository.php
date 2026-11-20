<?php
declare(strict_types=1);

namespace App\Repository;

use App\Domain\User;

interface UserRepository
{
    public function findByEmail(string $email): ?User;

    public function create(
        string $email,
        string $passwordHash,
    ): User;

    public function findById(int $id): ?User;
}