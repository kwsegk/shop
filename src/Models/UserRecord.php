<?php

namespace App\Models;

use Phalcon\Mvc\Model;

class UserRecord extends Model
{
    public ?int $id = null;
    public string $email;
    public string $password_hash;
    public string $role;
    public ?string $created_at = null;

    public function initialize(): void
    {
        $this->setSource('users');
        $this->setConnectionService('ormDb');
        $this->skipAttributesOnCreate(['created_at']);
    }
}
