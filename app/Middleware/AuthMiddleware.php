<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;

class AuthMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session)
    {
        $this->app = $app;
        $this->session = $session;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $user = $this->session->get('auth_user');
        if (!is_array($user)) {
            $this->app->redirect('/login');
            return false;
        }

        $role = $user['role'] ?? null;
        if (!is_string($role) || !in_array($role, $this->allowedRoles(), true)) {
            $this->app->halt(403, 'Accès interdit pour ce rôle.');
            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    protected function allowedRoles(): array
    {
        return ['visiteur', 'utilisateur', 'gestionnaire', 'admin'];
    }
}
