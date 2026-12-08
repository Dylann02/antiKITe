<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\BasketService;
use App\Utils\Config;
use App\Utils\ProductService;
use DomainException;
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

    /** @var BasketService */
    private $basket;

    /** @var ProductService */
    private $products;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        BasketService $basket,
        ProductService $products
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->basket = $basket;
        $this->products = $products;
    }

    public function catalogue(): void
    {
        $this->renderPage('shop/catalogue', 'catalogue', [
            'products' => $this->products->getActiveProducts(),
        ]);
    }

    public function basket(): void
    {
        $authUser = $this->session->get('auth_user');
        if (!is_array($authUser) || !isset($authUser['id']) || !is_int($authUser['id'])) {
            $this->app->halt(403, 'Compte utilisateur invalide.');
            return;
        }

        $basketData = $this->basket->getForUser($authUser['id']);
        $shippingCost = $basketData['itemCount'] > 0 ? 85.0 : 0.0;
        $basketData['shippingCost'] = $shippingCost;
        $basketData['total'] = $basketData['subtotal'] + $shippingCost;

        $this->renderPage('shop/basket', 'panier', $basketData);
    }

    public function addToBasket(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant d’article invalide.');
            return;
        }

        try {
            $this->basket->addItem($userId, (int) $productId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function updateBasketQuantity(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $quantity = filter_var(
            $this->app->request()->data->quantity ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null || $quantity === false || $quantity === null) {
            $this->app->halt(400, 'Identifiant d’article ou quantité invalide.');
            return;
        }

        try {
            $this->basket->setQuantity($userId, (int) $productId, (int) $quantity);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function removeFromBasket(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant d’article invalide.');
            return;
        }

        $this->basket->removeItem($userId, (int) $productId);
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function manager(): void
    {
        $this->renderPage('shop/manager', 'gestionnaire');
    }

    public function admin(): void
    {
        $this->renderPage('shop/admin', 'admin');
    }

    /**
     * @param array<string,mixed> $pageData
     */
    private function renderPage(string $template, string $currentPage, array $pageData = []): void
    {
        $csrfToken = $this->session->get('csrf_token');
        $this->app->render($template, array_merge([
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'currentPage' => $currentPage,
        ], $pageData));
    }

    private function requireUserId(): ?int
    {
        $authUser = $this->session->get('auth_user');
        if (!is_array($authUser) || !isset($authUser['id']) || !is_int($authUser['id'])) {
            $this->app->halt(403, 'Compte utilisateur invalide.');
            return null;
        }

        return $authUser['id'];
    }

    private function requireValidCsrfToken(): bool
    {
        $data = $this->app->request()->data;
        $submittedToken = (string) ($data->csrf_token ?? '');
        $sessionToken = $this->session->get('csrf_token');
        if (is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $submittedToken)) {
            return true;
        }

        $this->app->halt(400, 'Jeton de sécurité invalide.');
        return false;
    }
}
