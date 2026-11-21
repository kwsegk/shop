<?php
declare(strict_types=1);

namespace App\Http;

use App\Service\AuthService;
use App\Service\CurrentUser;
use App\Service\LoginRateLimiter;
use Phalcon\Http\Request;
use Phalcon\Http\ResponseInterface;
use Phalcon\Session\Manager;
use DomainException;

final class AuthHandler
{
    public function __construct(
        private AuthService $auth,
        private CurrentUser $currentUser,
        private Manager $session,
        private Request $request,
        private ResponseInterface $response,
        private CsrfProtection $csrf,
        private LoginRateLimiter $rateLimiter,
        private ClientConnection $client,
    ) {
        $this->response->setHeader('Cache-Control', 'no-store');
    }

    public function register(): ResponseInterface
    {
        [$email, $password] = $this->credentials();
        $user = $this->auth->register($email, $password);

        $this->response->setStatusCode(201);

        return $this->response->setJsonContent([
            'id' => $user->id,
            'email' => $user->email,
        ]);
    }

    public function login(): ResponseInterface
    {
        [$email, $password] = $this->credentials();
        $retryAfter = $this->rateLimiter->consume($this->client->ip);
        if ($retryAfter > 0) {
            $this->response->setHeader('Retry-After', (string) $retryAfter);
            throw new HttpException(429, 'Слишком много попыток входа');
        }

        try {
            $user = $this->auth->login($email, $password);
        } catch (DomainException) {
            throw HttpException::unauthorized();
        }

        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Не удалось обновить идентификатор сессии');
        }
        $this->session->set('user_id', $user->id);
        $this->session->remove('csrf_token');

        return $this->response->setJsonContent([
            'message' => 'Вход выполнен',
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    public function me(): ResponseInterface
    {
        $user = $this->currentUser->requireUser();

        return $this->response->setJsonContent([
            'id' => $user->id,
            'email' => $user->email,
            'csrfToken' => $this->csrf->token(),
        ]);
    }

    public function logout(): ResponseInterface
    {
        $cookie = session_get_cookie_params();
        unset($cookie['lifetime']);
        setcookie(session_name(), '', ['expires' => time() - 3600] + $cookie);
        $this->session->destroy();
        return $this->response->setJsonContent([
            'message' => 'Выход выполнен',
        ]);
    }

    public function csrfToken(): ResponseInterface
    {
        return $this->response->setJsonContent(['csrfToken' => $this->csrf->token()]);
    }

    /** @return array{string, string} */
    private function credentials(): array
    {
        $body = JsonBody::read($this->request);
        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;
        if (!is_string($email) || !is_string($password)) {
            throw HttpException::validation(['credentials' => 'Нужны email и password']);
        }

        return [$email, $password];
    }
}
