<?php
declare(strict_types=1);

namespace App\Http;

use Phalcon\Http\Request;
use Phalcon\Session\Manager;

final class CsrfProtection
{
    public function __construct(private Manager $session, private Request $request) {}

    public function token(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }
        return $token;
    }

    public function requireForSession(): void
    {
        if (!$this->session->has('user_id')) {
            return;
        }

        $token = $this->session->get('csrf_token');
        if (!is_string($token) || !hash_equals($token, $this->request->getHeader('X-CSRF-Token'))) {
            throw new HttpException(403, 'Недействительный CSRF-токен');
        }
    }
}
