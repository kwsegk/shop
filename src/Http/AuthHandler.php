<?php
declare(strict_types=1);

namespace App\Http;

use App\Service\AuthService;
use App\Service\CurrentUser;
use Phalcon\Http\Request;
use Phalcon\Http\Response;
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
        private Response $response,
    ) {}

    public function register(): ResponseInterface
    {
        $body = JsonBody::read($this->request);

        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;

        if (!is_string($email) || !is_string($password)) {
            throw HttpException::validation([
                'credentials' => 'Нужны email и password',
            ]);
        }

        $user = $this->auth->register($email, $password);

        $this->response->setStatusCode(201);

        return $this->response->setJsonContent([
            'id' => $user->id,
            'email' => $user->email,
        ]);
    }

    public function login(): ResponseInterface
    {
        $body = JsonBody::read($this->request);

        $email = $body['email'] ?? null;
        $password = $body['password'] ?? null;

        if (!is_string($email) || !is_string($password)) {
            throw HttpException::validation([
                'credentials' => 'Нужны email и password',
            ]);
        }

        try {
            $user = $this->auth->login($email, $password);
        } catch (DomainException $e) {
            throw HttpException::unauthorized();
        }

        $this->session->regenerateId(true);
        $this->session->set('user_id', $user->id);

        return $this->response->setJsonContent([
            'message' => 'Вход выполнен',
        ]);
    }

    public function me(): ResponseInterface
    {
        $user = $this->currentUser->requireUser();

        return $this->response->setJsonContent([
            'id' => $user->id,
            'email' => $user->email,
        ]);
    }

    public function logout(): ResponseInterface
    {
        $this->session->destroy();
        return $this->response->setJsonContent([
            'message' => 'Выход выполнен',
        ]);
    }
}