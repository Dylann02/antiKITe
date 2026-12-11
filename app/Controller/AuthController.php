<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLogModel;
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

    public function showRegistration(): void
    {
        $this->renderRegistration(null, ['prenom' => '', 'nom' => '', 'email' => '']);
    }

    public function register(): void
    {
        $data = $this->app->request()->data;
        $firstName = $this->formString($data->prenom ?? null);
        $lastName = $this->formString($data->nom ?? null);
        $email = strtolower($this->formString($data->email ?? null));
        $password = is_string($data->password ?? null) ? $data->password : '';
        $passwordConfirmation = is_string($data->password_confirmation ?? null)
            ? $data->password_confirmation
            : '';
        $csrfToken = is_string($data->csrf_token ?? null) ? $data->csrf_token : '';
        $formData = ['prenom' => $firstName, 'nom' => $lastName, 'email' => $email];

        if (!$this->hasValidCsrfToken($csrfToken)) {
            $this->app->halt(400, 'Jeton de sécurité invalide.');
            return;
        }

        if (
            $firstName === ''
            || $lastName === ''
            || strlen($firstName) > 100
            || strlen($lastName) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 254
        ) {
            $this->renderRegistration('Vérifiez votre prénom, votre nom et votre adresse email.', $formData);
            return;
        }
        if (strlen($password) < 8) {
            $this->renderRegistration('Le mot de passe doit contenir au moins 8 caractères.', $formData);
            return;
        }
        if (!hash_equals($password, $passwordConfirmation)) {
            $this->renderRegistration('Les mots de passe ne correspondent pas.', $formData);
            return;
        }

        $users = new UserModel($this->db);
        if (!$users->createForRegistration($firstName, $lastName, $email, $password)) {
            $this->renderRegistration('Cette adresse email est déjà utilisée.', $formData);
            return;
        }

        $user = $users->authenticate($email, $password);
        if ($user === null) {
            $this->app->halt(500, 'Impossible de finaliser la création du compte.');
            return;
        }

        $this->session->regenerate(true);
        $this->session->set('auth_user', $user);
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));
        $this->app->redirect($this->config->baseUrl() . 'panier');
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
            (new AuditLogModel($this->db))->recordFailedLogin($email);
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

    /**
     * @param array{prenom:string,nom:string,email:string} $formData
     */
    private function renderRegistration(?string $error, array $formData): void
    {
        $csrfToken = $this->session->get('csrf_token');
        $this->app->render('auth/register', [
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'error' => $error,
            'formData' => $formData,
        ]);
    }

    /**
     * @param mixed $value
     */
    private function formString($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
