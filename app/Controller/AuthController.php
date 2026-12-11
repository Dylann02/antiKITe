<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UserModel;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class AuthController
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var SimplePdo */
    private $db;

    /** @var Config */
    private $config;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, SimplePdo $db, Config $config)
    {
        $this->app = $app;
        $this->session = $session;
        $this->db = $db;
        $this->config = $config;
    }

    public function showLogin(): void
    {
        $this->renderLogin(null, '');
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

        $user = (new UserModel($this->db))->authenticate($email, $password);
        if ($user === null) {
            $this->renderLogin('Identifiant ou mot de passe incorrect.', $email);
            return;
        }

        $this->session->regenerate(true);
        $this->session->set('auth_user', $user);
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));

        $redirects = [
            'visiteur' => '/catalogue',
            'utilisateur' => '/panier',
            'gestionnaire' => '/gestionnaire',
            'admin' => '/admin',
        ];
        $this->app->redirect($redirects[$user['role']] ?? '/login');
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

        $this->app->redirect('/login');
    }

    private function hasValidCsrfToken(string $submittedToken): bool
    {
        $sessionToken = $this->session->get('csrf_token');

        return is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $submittedToken);
    }

    private function renderLogin(?string $error, string $email): void
    {
        $csrfToken = $this->session->get('csrf_token');

        $this->app->render('auth/login', [
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'error' => $error,
            'email' => $email,
            'showDemoCredentials' => $this->config->env() === 'development' && $this->config->isDebug(),
        ]);
    }
}
