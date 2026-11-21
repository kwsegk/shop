<?php
declare(strict_types=1);

namespace App\Repository\PdoRepository;

use App\Domain\Exception\EmailAlreadyRegistered;
use App\Domain\User;
use App\Domain\UserRole;
use App\Repository\UserRepository;
use PDO;
use PDOException;

final class PdoUserRepository implements UserRepository
{

    public function __construct(private readonly PDO $pdo) {}

    public function findByEmail(string $email): ?User
    {
        return $this->findOne('email = ?', $email);
    }

    public function create(string $email, string $passwordHash): User
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (email, password_hash)
             VALUES (:email, :password_hash)'
        );

        try {
            $stmt->execute([
                'email' => $email,
                'password_hash' => $passwordHash,
            ]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new EmailAlreadyRegistered('Этот email уже зарегистрирован', 0, $e);
            }
            throw $e;
        }

        return new User(
            (int) $this->pdo->lastInsertId(),
            $email,
            $passwordHash
        );
    }

    public function findById(int $id): ?User
    {
        return $this->findOne('id = ?', $id);
    }

    private function findOne(string $condition, int|string $value): ?User
    {
        $stmt = $this->pdo->prepare('SELECT id, email, password_hash, role FROM users WHERE ' . $condition);
        $stmt->execute([$value]);
        $row = $stmt->fetch();

        if ($row === false) {
            return null;
        }

        return new User(
            (int) $row['id'],
            $row['email'],
            $row['password_hash'],
            UserRole::from($row['role']),
        );
    }
}
