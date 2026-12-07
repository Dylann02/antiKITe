<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use flight\Engine;
use flight\Session;

class AuthController
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var AuthService */
    private $auth;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, AuthService $auth)
    {
        $this->app = $app;
        $this->session = $session;
        $this->auth = $auth;
    }

    public function showLogin(): void
    {
        $this->app->render('auth/login', [
            'error' => null,
            'email' => '',
        ]);
    }

    public function login(): void
    {
        $data = $this->app->request()->data;
        $email = trim((string) ($data->email ?? ''));
        $password = (string) ($data->password ?? '');
        $csrfToken = (string) ($data->csrf_token ?? '');

        if (!$this->hasValidCsrfToken($csrfToken)) {
            $this->app->halt(400, 'Jeton de sécurité invalide.');
            return;
        }

        $user = $this->auth->authenticate($email, $password);
        if ($user === null) {
            $this->app->render('auth/login', [
                'error' => 'Identifiant ou mot de passe incorrect.',
                'email' => $email,
            ]);
            return;
        }

        $this->session->regenerate(true);
        $this->session->set('auth_user', $user);
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));

        $this->app->redirect($user['role'] === 'visiteur' ? '/' : '/posts');
    }

    public function logout(): void
    {
        $data = $this->app->request()->data;
        $csrfToken = (string) ($data->csrf_token ?? '');

        if (!$this->hasValidCsrfToken($csrfToken)) {
            $this->app->halt(400, 'Jeton de sécurité invalide.');
            return;
        }

        $this->session->delete('auth_user');
        $this->session->regenerate(true);
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));

        $this->app->redirect('/');
    }

    private function hasValidCsrfToken(string $submittedToken): bool
    {
        $sessionToken = $this->session->get('csrf_token');

        return is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $submittedToken);
    }
}
