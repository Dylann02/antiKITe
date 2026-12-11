<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Model\UserModel;
use flight\Engine;
use flight\Session;
use PDO;

class AuthMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var PDO */
    private $db;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, PDO $db)
    {
        $this->app = $app;
        $this->session = $session;
        $this->db = $db;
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

        $userId = $user['id'] ?? null;
        if (!is_int($userId) || $userId < 1) {
            $this->session->delete('auth_user');
            $this->app->redirect('/login');
            return false;
        }

        $role = (new UserModel($this->db))->findRoleById($userId);
        if ($role === null) {
            $this->session->delete('auth_user');
            $this->app->redirect('/login');
            return false;
        }

        $user['role'] = $role;
        $this->session->set('auth_user', $user);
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
