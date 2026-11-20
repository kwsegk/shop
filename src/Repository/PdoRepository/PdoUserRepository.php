<?php
declare(strict_types=1);

namespace App\Repository\PdoRepository;

use App\Domain\User;
use App\Repository\UserRepository;
use PDO;

final class PdoUserRepository implements UserRepository
{

    public function __construct(
        private PDO $pdo,
    ){}
    public function findByEmail(string $email): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, email, password_hash
            FROM users 
            WHERE email = :email'
        );

        $stmt->execute([
            'email' => $email,
        ]);

        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        return new User(
            (int)$row['id'],
            $row['email'],
            $row['password_hash'],
        );
    }

    public function create(string $email, string $passwordHash): User
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (email, password_hash)
             VALUES (:email, :password_hash)'
        );

        $stmt->execute([
            'email' => $email,
            'password_hash' => $passwordHash,
        ]);

        return new User(
            (int) $this->pdo->lastInsertId(),
            $email,
            $passwordHash
        );
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, email, password_hash
         FROM users
         WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return new User(
            (int) $row['id'],
            $row['email'],
            $row['password_hash']
        );
    }

}