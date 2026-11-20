<?php
declare(strict_types=1);

namespace Tests;

use App\Domain\User;
use App\Repository\UserRepository;
use App\Service\AuthService;
use DomainException;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testLoginRejectsWrongPassword(): void
    {
        $user = new User(
            1,
            'test@example.com',
            password_hash(
                'correct-password',
                PASSWORD_DEFAULT
            )
        );

        $repository = $this->createStub(
            UserRepository::class
        );

        $repository
            ->method('findByEmail')
            ->willReturn($user);

        $service = new AuthService($repository);

        $this->expectException(
            DomainException::class
        );

        $service->login(
            'test@example.com',
            'wrong-password'
        );
    }
}