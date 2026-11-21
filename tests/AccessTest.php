<?php
declare(strict_types=1);

namespace Tests;

use App\Domain\User;
use App\Domain\UserRole;
use App\Http\AuthMiddleware;
use App\Http\CsrfProtection;
use App\Http\HttpException;
use App\Repository\UserRepository;
use App\Service\AuthorizationService;
use App\Service\CurrentUser;
use Phalcon\Di\FactoryDefault;
use Phalcon\Http\Request;
use Phalcon\Mvc\Micro;
use Phalcon\Session\ManagerInterface;
use PHPUnit\Framework\TestCase;

final class AccessTest extends TestCase
{
    public function testUnclassifiedRouteIsForbidden(): void
    {
        $app = new Micro(new FactoryDefault());
        $app->map('/unclassified', fn() => self::fail('Unclassified handler was called'));
        $app->before(new AuthMiddleware([]));

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Недостаточно прав');
        $app->handle('/unclassified');
    }

    public function testCurrentUserRequiresSession(): void
    {
        $session = $this->createStub(ManagerInterface::class);
        $session->method('get')->willReturn(null);
        $users = $this->createMock(UserRepository::class);
        $users->expects($this->never())->method('findById');

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Нужна авторизация');
        (new CurrentUser($users, $session))->requireUser();
    }

    public function testCurrentUserClearsDeletedAccountFromSession(): void
    {
        $session = $this->createMock(ManagerInterface::class);
        $session->method('get')->willReturn(10);
        $session->expects($this->once())->method('remove')->with('user_id');
        $users = $this->createStub(UserRepository::class);
        $users->method('findById')->willReturn(null);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Нужна авторизация');
        (new CurrentUser($users, $session))->requireUser();
    }

    public function testCurrentUserReusesVerifiedUserWithinRequest(): void
    {
        $user = new User(10, 'admin@example.test', 'hash', UserRole::Admin);
        $session = $this->createStub(ManagerInterface::class);
        $session->method('get')->willReturn(10);
        $users = $this->createMock(UserRepository::class);
        $users->expects($this->once())->method('findById')->with(10)->willReturn($user);

        $currentUser = new CurrentUser($users, $session);
        self::assertSame($user, $currentUser->requireUser());
        self::assertSame($user, $currentUser->requireUser());
    }

    public function testAuthorizationAllowsAdminAndForbidsUser(): void
    {
        $authorization = new AuthorizationService();
        $authorization->requireAdmin(new User(10, 'admin@example.test', 'hash', UserRole::Admin));

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Недостаточно прав');
        $authorization->requireAdmin(new User(11, 'user@example.test', 'hash'));
    }

    public function testCsrfAcceptsMatchingGuestSessionToken(): void
    {
        $session = $this->createMock(ManagerInterface::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('session-token');
        $request = $this->createMock(Request::class);
        $request->expects($this->once())->method('getHeader')->with('X-CSRF-Token')->willReturn('session-token');

        (new CsrfProtection($session, $request))->requireValidToken();
    }

    public function testCsrfRejectsMissingTokenEvenForGuest(): void
    {
        $session = $this->createStub(ManagerInterface::class);
        $session->method('get')->willReturn(null);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Недействительный CSRF-токен');
        (new CsrfProtection($session, $this->createStub(Request::class)))->requireValidToken();
    }

    public function testCsrfRejectsWrongTokenForAuthenticatedSession(): void
    {
        $session = $this->createStub(ManagerInterface::class);
        $session->method('has')->willReturn(true);
        $session->method('get')->willReturn('session-token');
        $request = $this->createStub(Request::class);
        $request->method('getHeader')->willReturn('another-token');

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Недействительный CSRF-токен');
        (new CsrfProtection($session, $request))->requireForSession();
    }
}
