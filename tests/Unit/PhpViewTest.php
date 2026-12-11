<?php

declare(strict_types=1);

namespace Tests\Unit;

use flight\template\View;
use PHPUnit\Framework\TestCase;

class PhpViewTest extends TestCase
{
    public function testViewsRenderAsPhpAndEscapeDynamicLoginValues(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $login = $view->fetch('auth/login', [
            'baseUrl' => '/',
            'authUser' => null,
            'csrfToken' => 'test-token',
            'error' => '<script>alert(1)</script>',
            'email' => 'test"<script>',
            'showDemoCredentials' => false,
        ]);
        $this->assertStringContainsString('<!DOCTYPE html>', $login);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $login);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $login);
        $this->assertStringContainsString('/assets/css/app.css', $login);

        foreach ([
            ['shop/catalogue', 'visiteur', 'catalogue', [['label' => 'Accueil', 'url' => null]]],
            ['shop/panier', 'utilisateur', 'panier', [
                ['label' => 'Accueil', 'url' => '/catalogue'],
                ['label' => 'Panier', 'url' => null],
            ]],
            ['shop/manager', 'gestionnaire', 'gestionnaire', [
                ['label' => 'Accueil', 'url' => '/catalogue'],
                ['label' => 'Gestionnaire', 'url' => null],
            ]],
            ['shop/admin', 'admin', 'admin', [
                ['label' => 'Accueil', 'url' => '/catalogue'],
                ['label' => 'Administration', 'url' => null],
            ]],
        ] as [$template, $role, $currentPage, $breadcrumbs]) {
            $viewData = [
                'baseUrl' => '/',
                'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => $role],
                'csrfToken' => 'test-token',
                'currentPage' => $currentPage,
                'breadcrumbs' => $breadcrumbs,
            ];
            if ($template === 'shop/catalogue') {
                $viewData['products'] = [];
            }
            if ($template === 'shop/panier') {
                $viewData += [
                    'panierId' => null,
                    'items' => [],
                    'itemCount' => 0,
                    'subtotal' => 0.0,
                    'shippingCost' => 0.0,
                    'total' => 0.0,
                    'address' => null,
                ];
            }
            $html = $view->fetch($template, $viewData);

            $this->assertStringContainsString('<!DOCTYPE html>', $html);
            $this->assertStringContainsString('/assets/css/app.css', $html);
            $this->assertStringContainsString('aria-label="Fil d’Ariane"', $html);
            $this->assertStringContainsString('aria-current="page"', $html);
            $this->assertStringNotContainsString('{{', $html);
        }
    }

    public function testLoginShowsDemoCredentialsOnlyWhenEnabled(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;
        $data = [
            'baseUrl' => '/',
            'authUser' => null,
            'csrfToken' => 'test-token',
            'error' => null,
            'email' => '',
            'showDemoCredentials' => true,
        ];

        $login = $view->fetch('auth/login', $data);
        foreach ([
            'visiteur@example.test',
            'utilisateur@example.test',
            'gestionnaire@example.test',
            'admin@example.test',
            'Mot de passe pour chaque compte',
        ] as $credential) {
            $this->assertStringContainsString($credential, $login);
        }

        $data['showDemoCredentials'] = false;
        $login = $view->fetch('auth/login', $data);
        $this->assertStringNotContainsString('visiteur@example.test', $login);
    }

    public function testAdminViewRendersDashboardMetricsAndRecentOrders(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/admin', [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Admin', 'role' => 'admin'],
            'csrfToken' => 'test-token',
            'currentPage' => 'admin',
            'metrics' => [
                'revenue' => 450.0,
                'orderCount' => 3,
                'pendingCount' => 1,
                'validatedCount' => 1,
                'shippedCount' => 1,
                'activeProductCount' => 2,
                'categoryCount' => 2,
                'uniquePieceCount' => 1,
            ],
            'recentOrders' => [[
                'reference' => '#CMD-009',
                'customer' => '<script>Client</script>',
                'manager' => 'Marc Durand',
                'city' => 'Lyon',
                'date' => '08/12/2026',
                'status' => 'Expédiée',
                'total' => 285.0,
            ]],
            'categorySales' => [[
                'name' => 'Mobilier',
                'revenue' => 200.0,
                'percentage' => 100,
            ]],
            'updatedAt' => '08/12/2026 12:00',
        ]);

        $this->assertStringContainsString('450,00 €', $html);
        $this->assertStringContainsString('#CMD-009', $html);
        $this->assertStringContainsString('&lt;script&gt;Client&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>Client</script>', $html);
        $this->assertStringContainsString('Expédiée', $html);
        $this->assertStringContainsString('Mobilier', $html);
        $this->assertStringContainsString('value="100"', $html);
    }

    public function testPanierViewRendersDynamicValuesAndEscapesProductNames(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/panier', [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'test-token',
            'currentPage' => 'panier',
            'panierId' => 9,
            'items' => [[
                'productId' => 1,
                'name' => '<script>alert(1)</script>',
                'urlimage' => 'assets/images/pendule.jpg',
                'epoque' => 'XVIIIe',
                'quantity' => 2,
                'unitPrice' => 12.5,
                'subtotal' => 25.0,
            ]],
            'itemCount' => 2,
            'subtotal' => 25.0,
            'shippingCost' => 85.0,
            'total' => 110.0,
            'address' => [
                'nom' => 'Delacroix',
                'prenom' => 'Claire',
                'telephone' => null,
                'rue' => '14 Rue de Turenne',
                'ville' => 'Paris',
                'code_postal' => '75004',
                'pays' => 'France',
            ],
        ]);

        $this->assertStringContainsString('PAN-009', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('25,00 €', $html);
        $this->assertStringContainsString('110,00 €', $html);
        $this->assertStringContainsString('14 Rue de Turenne', $html);
        $this->assertStringContainsString('src="/assets/images/pendule.jpg"', $html);
        $this->assertStringContainsString('/panier/commander', $html);
        $this->assertStringContainsString('name="csrf_token" value="test-token"', $html);
    }

    public function testPanierViewOffersAddressFormWhenAddressIsMissing(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/panier', [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'test-token',
            'currentPage' => 'panier',
            'panierId' => null,
            'items' => [],
            'itemCount' => 0,
            'subtotal' => 0.0,
            'shippingCost' => 0.0,
            'total' => 0.0,
            'address' => null,
        ]);

        $this->assertStringContainsString('/panier/adresse', $html);
        $this->assertStringContainsString('name="rue"', $html);
        $this->assertStringContainsString('name="code_postal"', $html);
        $this->assertStringContainsString('name="ville"', $html);
        $this->assertStringContainsString('name="pays"', $html);
        $this->assertStringContainsString('name="csrf_token" value="test-token"', $html);
    }

    public function testCatalogueViewRendersProductsAndOnlyOffersCartActionsToUsers(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;
        $product = [
            'id' => 3,
            'name' => '<script>alert(1)</script>',
            'description' => null,
            'image' => null,
            'urlimage' => 'assets/images/pendule.jpg',
            'price' => 640.0,
            'stock' => 2,
            'epoque' => '1925',
            'etat' => 'Bon état',
            'category' => 'Luminaires',
        ];
        $data = [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'test-token',
            'currentPage' => 'catalogue',
            'products' => [$product],
        ];

        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('name="product_id" value="3"', $html);
        $this->assertStringContainsString('/panier/ajouter', $html);

        $data['authUser']['role'] = 'visiteur';
        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringNotContainsString('/panier/ajouter', $html);
    }
}
