<?php

namespace App\Repository\OrmRepository;

use App\Domain\User;
use App\Models\UserRecord;
use App\Repository\UserRepository;
use RuntimeException;

class PdoUserRepository implements UserRepository
{
    public function findByEmail(string $email): ?User
    {
        $record = UserRecord::findFirst([
            "conditions" => "email = :email:",
            "bind" => [
                "email" => $email
            ]
        ]);
        return $this->toDomain($record);
    }

    public function create(string $email, string $passwordHash): User
    {
        $record = new UserRecord();

        $record->email = $email;
        $record->password_hash = $passwordHash;

        if (!$record->save()) {
            throw new RuntimeException(
                'Не удалось создать пользователя'
            );
        }

        return $this->toDomain($record);
    }

    public function findById(int $id): ?User
    {
        $record = UserRecord::findFirst([
            'conditions' => 'id=:id:',
            'bind' => [
                'id' => $id
            ]
        ]);

        return $this->toDomain($record);
    }

    private function toDomain(UserRecord $record): User
    {
        return new User(
            (int) $record->id,
            $record->email,
            $record->password_hash
        );
    }

}