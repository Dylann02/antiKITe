<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use flight\Engine;
use flight\Session;

class ShopPagesController
{
    /** @var Engine */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, Config $config, Session $session)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
    }

    public function catalogue(): void
    {
        $this->renderPage('shop/catalogue', 'catalogue');
    }

    public function basket(): void
    {
        $this->renderPage('shop/basket', 'panier');
    }

    public function manager(): void
    {
        $this->renderPage('shop/manager', 'gestionnaire');
    }

    public function admin(): void
    {
        $this->renderPage('shop/admin', 'admin');
    }

    private function renderPage(string $template, string $currentPage): void
    {
        $csrfToken = $this->session->get('csrf_token');
        $this->app->render($template, [
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'currentPage' => $currentPage,
        ]);
    }
}
