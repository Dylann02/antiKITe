<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use flight\Engine;
use flight\Session;
use PDO;

abstract class BaseController
{
    /** @var Engine */
    protected $app;

    /** @var Config */
    protected $config;

    /** @var Session */
    protected $session;

    /** @var PDO */
    protected $db;

    public function __construct(Engine $app, Config $config, Session $session, PDO $db)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->db = $db;
    }

    /**
     * @param array<string,mixed> $pageData
     */
    protected function renderPage(string $template, string $currentPage, array $pageData = []): void
    {
        $csrfToken = $this->session->get('csrf_token');
        $this->app->render($template, array_merge([
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'cspNonce' => (string) $this->app->get('csp_nonce'),
            'currentPage' => $currentPage,
            'breadcrumbs' => $this->breadcrumbs($currentPage),
        ], $pageData));
    }

    /**
     * @return list<array{label:string,url:?string}>
     */
    private function breadcrumbs(string $currentPage): array
    {
        $catalogueUrl = $this->config->baseUrl() . 'catalogue';
        $labels = [
            'catalogue' => 'Catalogue',
            'panier' => 'Panier',
            'gestionnaire' => 'Gestionnaire',
            'admin' => 'Administration',
            'admin-order' => 'Détail de commande',
            'journal' => 'Journal des actions',
        ];
        if (!isset($labels[$currentPage])) {
            return [];
        }

        if ($currentPage === 'catalogue') {
            return [['label' => 'Accueil', 'url' => null]];
        }

        return [
            ['label' => 'Accueil', 'url' => $catalogueUrl],
            ['label' => $labels[$currentPage], 'url' => null],
        ];
    }

    protected function requireUserId(): ?int
    {
        $authUser = $this->session->get('auth_user');
        if (!is_array($authUser) || !isset($authUser['id']) || !is_int($authUser['id'])) {
            $this->app->halt(403, 'Compte utilisateur invalide.');
            return null;
        }

        return $authUser['id'];
    }

    protected function requireValidCsrfToken(): bool
    {
        $submittedToken = $this->app->request()->data->csrf_token ?? null;
        $sessionToken = $this->session->get('csrf_token');
        if (
            is_string($submittedToken)
            && is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $submittedToken)
        ) {
            return true;
        }

        $this->app->halt(400, 'Jeton de sécurité invalide.');
        return false;
    }

    /**
     * Convert scalar form values to trimmed text and reject array/object input.
     *
     * @param mixed $value
     */
    protected function requestString($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
