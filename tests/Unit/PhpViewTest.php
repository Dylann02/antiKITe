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
        $this->assertStringContainsString('/inscription', $login);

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

    public function testRegistrationViewRendersEscapedFormAndLoginLink(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('auth/register', [
            'baseUrl' => '/',
            'csrfToken' => 'registration-token',
            'error' => '<script>Erreur</script>',
            'formData' => [
                'prenom' => '<script>Nina</script>',
                'nom' => 'Martin',
                'email' => 'nina@example.test',
            ],
        ]);

        $this->assertStringContainsString('action="/inscription"', $html);
        $this->assertStringContainsString('name="prenom"', $html);
        $this->assertStringContainsString('name="nom"', $html);
        $this->assertStringContainsString('name="email"', $html);
        $this->assertStringContainsString('name="password_confirmation"', $html);
        $this->assertStringContainsString('name="csrf_token" value="registration-token"', $html);
        $this->assertStringContainsString('&lt;script&gt;Nina&lt;/script&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;Erreur&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>Nina</script>', $html);
        $this->assertStringContainsString('/login', $html);
    }

    public function testProfileViewsRenderDetailsAndEditForm(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;
        $profile = [
            'id' => 7,
            'nom' => '<script>Martin</script>',
            'prenom' => 'Nina',
            'email' => 'nina@example.test',
            'telephone' => null,
            'created_at' => null,
        ];
        $sharedData = [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Nina Martin', 'role' => 'utilisateur'],
            'csrfToken' => 'profile-token',
            'currentPage' => 'profil',
            'profile' => $profile,
        ];

        $showHtml = $view->fetch('profile/show', $sharedData + ['successMessage' => null]);
        $this->assertStringContainsString('Mon profil', $showHtml);
        $this->assertStringContainsString('href="/profil"', $showHtml);
        $this->assertStringContainsString('/profil/modifier', $showHtml);
        $this->assertStringContainsString('&lt;script&gt;Martin&lt;/script&gt;', $showHtml);
        $this->assertStringNotContainsString('<script>Martin</script>', $showHtml);

        $sharedData['authUser']['role'] = 'admin';
        $adminHtml = $view->fetch('profile/show', $sharedData + ['successMessage' => null]);
        $this->assertStringNotContainsString('class="account-name" href="/profil"', $adminHtml);

        $sharedData['authUser']['role'] = 'utilisateur';
        $editHtml = $view->fetch('profile/edit', $sharedData + ['errorMessage' => null]);
        $this->assertStringContainsString('action="/profil/modifier"', $editHtml);
        $this->assertStringContainsString('name="csrf_token" value="profile-token"', $editHtml);
        $this->assertStringContainsString('name="prenom"', $editHtml);
        $this->assertStringContainsString('name="telephone"', $editHtml);
        $this->assertStringContainsString('value="nina@example.test"', $editHtml);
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
                'id' => 9,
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
        $this->assertStringContainsString('href="/admin/commande?id=9"', $html);
        $this->assertStringContainsString('Mobilier', $html);
        $this->assertStringContainsString('value="100"', $html);
    }

    public function testAdminOrderViewRendersStatusHistoryChronologically(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/admin-order', [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Admin', 'role' => 'admin'],
            'csrfToken' => 'test-token',
            'currentPage' => 'admin-order',
            'breadcrumbs' => [
                ['label' => 'Accueil', 'url' => '/catalogue'],
                ['label' => 'Détail de commande', 'url' => null],
            ],
            'order' => [
                'id' => 9,
                'reference' => '#CMD-009',
                'status' => 'Expédiée',
                'total' => 285.0,
                'date' => '2026-12-11 12:00:00',
                'customer' => 'Nina Martin',
                'city' => 'Lyon',
                'manager' => 'Marc Durand',
            ],
            'statusHistory' => [
                [
                    'id' => 1,
                    'ancien_statut' => null,
                    'nouveau_statut' => 'En attente',
                    'user_id' => 7,
                    'user_name' => 'Nina Martin',
                    'date_changement' => '2026-12-11 12:00:00',
                ],
                [
                    'id' => 2,
                    'ancien_statut' => 'En attente',
                    'nouveau_statut' => 'Validée',
                    'user_id' => 8,
                    'user_name' => 'Marc Durand',
                    'date_changement' => '2026-12-11 12:30:00',
                ],
            ],
        ]);

        $this->assertStringContainsString('Détail #CMD-009', $html);
        $this->assertStringContainsString('En attente → Validée', $html);
        $this->assertLessThan(
            strpos($html, 'En attente → Validée'),
            strpos($html, 'Commande créée · En attente')
        );
        $this->assertStringContainsString('Marc Durand', $html);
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

    public function testPanierViewShowsStockErrorOnlyInNonceProtectedPopup(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/panier', [
            'baseUrl' => '/',
            'cspNonce' => 'popup-nonce',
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
            'successMessage' => null,
            'errorMessage' => null,
            'popupMessage' => 'La quantité demandée dépasse le stock disponible.',
        ]);

        $this->assertStringContainsString('<script nonce="popup-nonce">', $html);
        $this->assertStringContainsString('window.alert(', $html);
        $this->assertStringContainsString('La quantit\\u00e9 demand\\u00e9e d\\u00e9passe le stock disponible.', $html);
        $this->assertStringNotContainsString('manager-feedback-error', $html);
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
            'cspNonce' => 'test-nonce',
            'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'test-token',
            'currentPage' => 'catalogue',
            'products' => [$product],
            'categoryOptions' => [['id' => 1, 'libelle' => 'Horlogerie']],
            'stateOptions' => ['Bon état'],
            'selectedCategory' => 1,
            'selectedState' => 'Bon état',
        ];

        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('name="product_id" value="3"', $html);
        $this->assertStringContainsString('/panier/ajouter', $html);
        $this->assertStringContainsString('/catalogue/produit?id=3', $html);
        $this->assertStringContainsString('name="categorie"', $html);
        $this->assertStringContainsString('name="etat"', $html);
        $this->assertStringContainsString('<option value="1" selected>', $html);
        $this->assertStringContainsString('<option value="Bon état" selected>', $html);

        $data['authUser']['role'] = 'gestionnaire';
        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringContainsString('/gestionnaire?modifier=3', $html);
        $this->assertStringContainsString('/gestionnaire/produits/supprimer', $html);
        $this->assertStringContainsString('data-confirm="Voulez-vous vraiment supprimer ce produit ?"', $html);
        $this->assertStringContainsString('<script nonce="test-nonce" src="/assets/js/confirm-delete.js" defer></script>', $html);
        $this->assertStringContainsString('name="categorie"', $html);
        $this->assertStringContainsString('name="etat"', $html);
        $this->assertStringNotContainsString('/panier/ajouter', $html);

        $data['authUser']['role'] = 'visiteur';
        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringNotContainsString('/panier/ajouter', $html);
        $this->assertStringNotContainsString('/gestionnaire/produits/supprimer', $html);
        $this->assertStringNotContainsString('/gestionnaire?modifier=3', $html);
        $this->assertStringContainsString('name="categorie"', $html);
        $this->assertStringContainsString('name="etat"', $html);

        $data['authUser']['role'] = 'admin';
        $html = $view->fetch('shop/catalogue', $data);
        $this->assertStringContainsString('name="categorie"', $html);
        $this->assertStringContainsString('name="etat"', $html);
    }

    public function testProductDetailActionsAreLimitedByRole(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;
        $product = [
            'id' => 3,
            'name' => 'Pendule ancienne',
            'description' => 'Mouvement restauré',
            'image' => null,
            'urlimage' => null,
            'price' => 640.0,
            'stock' => 2,
            'epoque' => '1925',
            'etat' => 'Bon état',
            'category' => 'Horlogerie',
        ];
        foreach (['utilisateur', 'gestionnaire', 'visiteur', 'admin'] as $role) {
            $html = $view->fetch('shop/product-detail', [
                'baseUrl' => '/',
                'cspNonce' => 'test-nonce',
                'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => $role],
                'csrfToken' => 'test-token',
                'currentPage' => 'catalogue',
                'product' => $product,
            ]);

            $this->assertStringContainsString('Pendule ancienne', $html);
            $this->assertStringContainsString('Mouvement restauré', $html);
            if ($role === 'utilisateur') {
                $this->assertStringContainsString('Ajouter à mon panier', $html);
                $this->assertStringContainsString('/panier/ajouter', $html);
                $this->assertStringNotContainsString('/gestionnaire/produits/supprimer', $html);
            } elseif ($role === 'gestionnaire') {
                $this->assertStringContainsString('/gestionnaire?modifier=3', $html);
                $this->assertStringContainsString('/gestionnaire/produits/supprimer', $html);
                $this->assertStringContainsString('Voulez-vous vraiment supprimer ce produit ?', $html);
            } else {
                $this->assertStringNotContainsString('/panier/ajouter', $html);
                $this->assertStringNotContainsString('/gestionnaire?modifier=3', $html);
                $this->assertStringNotContainsString('/gestionnaire/produits/supprimer', $html);
            }
        }
    }

    public function testManagerViewUsesProductEditActionWhenEditing(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/app/views');
        $view->extension = '.php';
        $view->restrictToPath = true;

        $html = $view->fetch('shop/manager', [
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire'],
            'csrfToken' => 'test-token',
            'currentPage' => 'gestionnaire',
            'productForm' => [
                'nom' => 'Pendule ancienne',
                'categorie_id' => '1',
                'epoque' => '',
                'etat' => '',
                'prix' => '125.50',
                'stock' => '2',
                'description' => '',
            ],
            'editingProductId' => 12,
            'categories' => [['id' => 1, 'libelle' => 'Horlogerie']],
            'recentOrders' => [],
            'pendingCount' => 0,
            'validatedCount' => 0,
            'shippedCount' => 0,
        ]);

        $this->assertStringContainsString('Modifier une antiquité', $html);
        $this->assertStringContainsString('action="/gestionnaire/produits/modifier"', $html);
        $this->assertStringContainsString('name="product_id" value="12"', $html);
        $this->assertStringContainsString('value="Pendule ancienne"', $html);
        $this->assertStringContainsString('Enregistrer les modifications', $html);
    }
}
