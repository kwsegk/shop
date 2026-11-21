<?php
declare(strict_types=1);

namespace App\Repository\OrmRepository;

use App\Domain\Exception\EmailAlreadyRegistered;
use App\Domain\User;
use App\Domain\UserRole;
use App\Models\UserRecord;
use App\Repository\UserRepository;
use PDOException;
use RuntimeException;

class OrmUserRepository implements UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return $this->findOne('email = :value:', $email);
    }

    public function create(string $email, string $passwordHash): User
    {
        $record = new UserRecord();

        $record->email = $email;
        $record->password_hash = $passwordHash;
        $record->role = UserRole::User->value;

        try {
            if ($record->save()) {
                return $this->toDomain($record);
            }
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new EmailAlreadyRegistered('Этот email уже зарегистрирован', 0, $e);
            }
            throw $e;
        }

        foreach ($record->getMessages() as $message) {
            if ($message->getType() === 'Uniqueness') {
                throw new EmailAlreadyRegistered('Этот email уже зарегистрирован');
            }
        }
        throw new RuntimeException('Не удалось создать пользователя');
    }

    public function findById(int $id): ?User
    {
        return $this->findOne('id = :value:', $id);
    }

    private function findOne(string $condition, int|string $value): ?User
    {
        $record = UserRecord::findFirst([
            'conditions' => $condition,
            'bind' => ['value' => $value],
        ]);

        return $record ? $this->toDomain($record) : null;
    }

    private function toDomain(UserRecord $record): User
    {
        return new User(
            (int) $record->id,
            $record->email,
            $record->password_hash,
            UserRole::from($record->role),
        );
    }
}
