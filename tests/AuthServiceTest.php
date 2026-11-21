<?php
declare(strict_types=1);

namespace Tests;

use App\Domain\User;
use App\Repository\UserRepository;
use App\Service\AuthService;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testRegisterNormalizesEmailAndStoresPasswordHash(): void
    {
        $password = 'correct-password';
        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->once())->method('create')->with(
            'test@example.com',
            $this->callback(static fn(string $hash): bool => password_verify($password, $hash)),
        )->willReturnCallback(static fn(string $email, string $hash): User => new User(1, $email, $hash));

        $user = (new AuthService($repository))->register(' TEST@EXAMPLE.COM ', $password);
        self::assertSame('test@example.com', $user->email);
    }

    public function testRegisterRejectsShortPasswordBeforeSaving(): void
    {
        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->never())->method('create');

        $this->expectException(InvalidArgumentException::class);
        (new AuthService($repository))->register('test@example.com', 'short');
    }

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
