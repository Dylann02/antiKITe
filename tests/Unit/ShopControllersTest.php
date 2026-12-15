<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminController;
use App\Controller\CatalogueController;
use App\Controller\GestionnaireController;
use App\Controller\PanierController;
use App\Controller\ProfileController;
use App\Model\AuditLogModel;
use App\Model\OrderStatusHistoryModel;
use App\Utils\Config;
use Dice\Dice;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PDO;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Support\DatabaseTestCase;

class ShopControllersTest extends DatabaseTestCase
{
    public function testControllerReceivesTheSharedPdoConnectionThroughDice(): void
    {
        $db = $this->createDatabase();
        $app = $this->createApp(new \stdClass());
        $app->expects($this->once())->method('render')->with(
            'shop/catalogue',
            $this->callback(static function (array $data): bool {
                return $data['products'] === [];
            })
        );
        $session = $this->createSession();
        $config = new Config(['app' => ['base_url' => '/']]);
        $container = (new Dice())->addRule('*', [
            'substitutions' => [
                Engine::class => $app,
                Config::class => $config,
                Session::class => $session,
                PDO::class => $db,
            ],
        ]);

        $controller = $container->create(CatalogueController::class);
        if (!$controller instanceof CatalogueController) {
            self::fail('Dice did not construct the catalogue controller.');
        }
        $controller->index();
    }

    public function testCatalogueControllerAppliesCategoryAndStateFilters(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'visiteur');
        $this->seedProduct($db, 1, 'Pendule', 100.0, 2);
        $db->exec("UPDATE produit SET etat = 'À restaurer' WHERE id = 1");
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (2, 'Mobilier')");
        $db->exec(
            "INSERT INTO produit (id, nom, prix, stock, etat, categorie_id, actif, created_by)
             VALUES (2, 'Commode', 250, 1, 'Bon état', 2, 1, 1)"
        );
        $request = new \stdClass();
        $request->data = new Collection();
        $request->query = new Collection(['categorie' => '2', 'etat' => 'Bon état']);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/catalogue', $this->callback(static function (array $data): bool {
                return array_column($data['products'], 'id') === [2]
                    && $data['selectedCategory'] === 2
                    && $data['selectedState'] === 'Bon état'
                    && count($data['categoryOptions']) === 2
                    && $data['stateOptions'] === ['Bon état', 'À restaurer'];
            }));

        (new CatalogueController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        ))->index();
    }

    public function testCatalogueControllerRendersRequestedProductDetails(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'visiteur');
        $this->seedProduct($db, 1, 'Pendule détaillée', 640.0, 2);
        $request = new \stdClass();
        $request->data = new Collection();
        $request->query = new Collection(['id' => '1']);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/product-detail', $this->callback(static function (array $data): bool {
                return $data['product']['id'] === 1
                    && $data['product']['name'] === 'Pendule détaillée'
                    && $data['product']['category'] === 'Horlogerie';
            }));

        (new CatalogueController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        ))->showProduct();
    }

    public function testProfileControllerRendersOnlyAuthenticatedUsersProfile(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'nina@example.test');
        $db->exec("UPDATE users SET telephone = '0600000000' WHERE id = 1");
        $request = new \stdClass();
        $request->data = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('profile/show', $this->callback(static function (array $data): bool {
                return $data['profile']['id'] === 1
                    && $data['profile']['email'] === 'nina@example.test'
                    && $data['profile']['telephone'] === '0600000000';
            }));

        (new ProfileController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        ))->show();
    }

    public function testProfileControllerUpdatesCurrentUserAfterCsrfValidation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'ancien@example.test');
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'prenom' => 'Nina',
            'nom' => 'Martin',
            'email' => 'Nina@Example.test',
            'telephone' => '0600000000',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/profil');
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) {
            if ($key === 'auth_user') {
                return ['id' => 1, 'name' => 'Compte Utilisateur', 'email' => 'ancien@example.test', 'role' => 'utilisateur'];
            }
            return $key === 'csrf_token' ? 'valid-token' : null;
        });
        $session->expects($this->exactly(2))->method('set')->willReturnCallback(
            static function (string $key, $value) use ($session): Session {
                return $session;
            }
        );

        (new ProfileController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->update();

        $profile = $this->statement($db, 'SELECT prenom, nom, email, telephone FROM users WHERE id = 1')
            ->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'prenom' => 'Nina',
            'nom' => 'Martin',
            'email' => 'nina@example.test',
            'telephone' => '0600000000',
        ], $profile);
    }

    public function testSplitControllersRenderTheirOwnPages(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $request = new \stdClass();
        $request->data = new \stdClass();
        $app = $this->createApp($request);
        $rendered = [];
        $app->method('render')->willReturnCallback(
            static function (string $template, array $data) use (&$rendered): void {
                $rendered[$template] = $data;
            }
        );
        $session = $this->createSession();
        $config = new Config(['app' => ['base_url' => '/']]);

        (new CatalogueController($app, $config, $session, $db))->index();
        (new PanierController($app, $config, $session, $db))->index();
        (new GestionnaireController($app, $config, $session, $db))->index();
        (new AdminController($app, $config, $session, $db))->index();

        $this->assertSame(
            ['shop/catalogue', 'shop/panier', 'shop/manager', 'shop/admin'],
            array_keys($rendered)
        );
        $this->assertSame(
            [['label' => 'Accueil', 'url' => null]],
            $rendered['shop/catalogue']['breadcrumbs']
        );
        $this->assertSame([
            ['label' => 'Accueil', 'url' => '/catalogue'],
            ['label' => 'Administration', 'url' => null],
        ], $rendered['shop/admin']['breadcrumbs']);
        $this->assertSame([], $rendered['shop/catalogue']['products']);
        $this->assertSame([
            'panierId' => null,
            'items' => [],
            'itemCount' => 0,
            'subtotal' => 0.0,
            'shippingCost' => 0.0,
            'total' => 0.0,
            'address' => null,
        ], array_intersect_key($rendered['shop/panier'], array_flip([
            'panierId',
            'items',
            'itemCount',
            'subtotal',
            'shippingCost',
            'total',
            'address',
        ])));
        $this->assertSame(0, $rendered['shop/manager']['pendingCount']);
        $this->assertSame([], $rendered['shop/manager']['categories']);
        $this->assertSame(0, $rendered['shop/admin']['metrics']['orderCount']);
    }

    public function testPanierControllerAddsAnArticleAfterCsrfValidation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (1, 'Horlogerie')");
        $db->exec(
            "INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by)
             VALUES (1, 'Pendule', 10, 2, 1, 1, 1)"
        );

        $request = new \stdClass();
        $request->data = (object) ['csrf_token' => 'valid-token', 'product_id' => '1'];
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');

        $controller = new PanierController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        );
        $controller->ajouterProduit();

        $this->assertSame(
            1,
            (int) $this->statement($db, 'SELECT quantite FROM detail_panier')->fetchColumn()
        );
    }

    public function testPanierControllerRedirectsWithPopupWhenQuantityExceedsStock(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedProduct($db, 1, 'Pendule', 10.0, 2);
        $panier = new \App\Model\PanierModel($db);
        $panier->addProduct(1, 1);
        $panier->addProduct(1, 1);

        $request = new \stdClass();
        $request->data = (object) [
            'csrf_token' => 'valid-token',
            'product_id' => '1',
            'quantity' => '3',
        ];
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');
        $session = $this->createSession();
        $session->expects($this->once())->method('set')->with(
            'panier_popup',
            'La quantité demandée dépasse le stock disponible.'
        );

        (new PanierController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->modifierQuantite();

        $quantity = $this->statement($db, 'SELECT quantite FROM detail_panier')->fetchColumn();
        $this->assertSame(2, (int) $quantity);
    }

    public function testPanierControllerPlacesOrderWhenSharedValidationPasses(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedProduct($db, 1, 'Pendule', 10.0, 2);
        (new \App\Model\PanierModel($db))->addProduct(1, 1);
        (new \App\Model\PanierModel($db))->addProduct(1, 1);
        (new \App\Model\AdresseModel($db))->createForUser(1, '1 rue', 'Paris', '75001', 'France');

        $request = new \stdClass();
        $request->data = (object) ['csrf_token' => 'valid-token'];
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) {
            if ($key === 'auth_user') {
                return ['id' => 1, 'name' => 'Compte Utilisateur', 'role' => 'utilisateur'];
            }
            if ($key === 'csrf_token') {
                return 'valid-token';
            }
            return null;
        });
        $session->expects($this->once())->method('set')->with(
            'order_flash',
            'Votre commande a été envoyée au gestionnaire pour validation.'
        );

        (new PanierController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->passerCommande();

        $order = $this->statement(
            $db,
            'SELECT user_id, total, statut FROM commande'
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(1, (int) $order['user_id']);
        $this->assertSame(105.0, (float) $order['total']);
        $this->assertSame('En attente', $order['statut']);
    }

    public function testPanierControllerRefusesOrderWhenSharedValidationFails(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedProduct($db, 1, 'Pendule', 10.0, 2);
        (new \App\Model\PanierModel($db))->addProduct(1, 1);
        (new \App\Model\AdresseModel($db))->createForUser(1, '1 rue', 'Paris', '75001', 'France');

        $request = new \stdClass();
        $request->data = (object) ['csrf_token' => 'valid-token'];
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) {
            if ($key === 'auth_user') {
                return ['id' => 1, 'name' => '', 'role' => 'utilisateur'];
            }
            if ($key === 'csrf_token') {
                return 'valid-token';
            }
            return null;
        });
        $session->expects($this->once())->method('set')->with(
            'order_error',
            'Commande refusée : client : obligatoire'
        );

        (new PanierController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->passerCommande();

        $this->assertSame(
            0,
            (int) $this->statement($db, 'SELECT COUNT(*) FROM commande')->fetchColumn()
        );
    }

    public function testGestionnaireControllerCreatesProductFromValidatedForm(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (1, 'Horlogerie')");

        $request = new Request();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'nom' => 'Pendule ancienne',
            'categorie_id' => '1',
            'epoque' => 'XVIIIe',
            'etat' => 'Bon état',
            'prix' => '125.50',
            'stock' => '2',
            'description' => 'Mouvement révisé',
        ]);
        $request->files = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/gestionnaire');

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) {
            if ($key === 'auth_user') {
                return ['id' => 1, 'name' => 'Compte test', 'role' => 'gestionnaire'];
            }
            if ($key === 'csrf_token') {
                return 'valid-token';
            }
            return null;
        });

        (new GestionnaireController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->createProduct();

        $product = $this->statement($db, 'SELECT nom, prix, stock, created_by FROM produit')
            ->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'nom' => 'Pendule ancienne',
            'prix' => 125.5,
            'stock' => 2,
            'created_by' => 1,
        ], $product);
    }

    public function testGestionnaireControllerLoadsProductIntoEditForm(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule à modifier', 125.5, 2);
        $request = new \stdClass();
        $request->data = new Collection();
        $request->query = new Collection(['modifier' => '1']);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/manager', $this->callback(static function (array $data): bool {
                return $data['editingProductId'] === 1
                    && $data['productForm']['nom'] === 'Pendule à modifier'
                    && $data['productForm']['prix'] === '125.5'
                    && $data['productForm']['stock'] === '2';
            }));

        (new GestionnaireController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        ))->index();
    }

    public function testGestionnaireControllerUpdatesProductAfterCsrfValidation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 50.0, 3);
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (2, 'Mobilier')");
        $request = new Request();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'product_id' => '1',
            'nom' => 'Pendule restaurée',
            'categorie_id' => '2',
            'epoque' => 'XIXe',
            'etat' => 'Bon état',
            'prix' => '75.50',
            'stock' => '2',
            'description' => 'Mouvement révisé',
        ]);
        $request->files = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/catalogue');
        $session = $this->createSession();
        $session->expects($this->once())->method('set')->with('catalogue_flash', 'Le produit a été modifié.');

        (new GestionnaireController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->updateProduct();

        $product = $this->statement(
            $db,
            'SELECT nom, categorie_id, epoque, etat, prix, stock, description FROM produit WHERE id = 1'
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'nom' => 'Pendule restaurée',
            'categorie_id' => 2,
            'epoque' => 'XIXe',
            'etat' => 'Bon état',
            'prix' => 75.5,
            'stock' => 2,
            'description' => 'Mouvement révisé',
        ], $product);
    }

    public function testGestionnaireControllerDeletesProductAfterCsrfValidation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 50.0, 3);
        $request = new \stdClass();
        $request->data = new Collection(['csrf_token' => 'valid-token', 'product_id' => '1']);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/catalogue');
        $session = $this->createSession();
        $session->expects($this->once())->method('set')->with('catalogue_flash', 'Le produit a été supprimé.');

        (new GestionnaireController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->deleteProduct();

        $this->assertSame(0, (int) $this->statement($db, 'SELECT COUNT(*) FROM produit')->fetchColumn());
    }

    public function testAdminControllerChangesAnotherUsersRoleAfterCsrfValidation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'admin');
        $this->seedUser($db, 2, 'utilisateur');
        $this->seedUser($db, 3, 'gestionnaire');
        $role = $this->statement($db, "SELECT id FROM role WHERE libelle = 'gestionnaire'")->fetchColumn();
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'user_id' => '2',
            'role_id' => (string) $role,
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/admin');
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'auth_user'
                ? ['id' => 1, 'name' => 'Admin test', 'role' => 'admin']
                : ($key === 'csrf_token' ? 'valid-token' : null);
        });
        $session->expects($this->once())
            ->method('set')
            ->with('admin_flash', 'Le rôle de l’utilisateur a été modifié.');

        (new AdminController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        ))->changeUserRole();

        $this->assertSame('gestionnaire', $this->statement(
            $db,
            'SELECT role.libelle FROM users JOIN role ON role.id = users.role_id WHERE users.id = 2'
        )->fetchColumn());
        $this->assertSame(AuditLogModel::ACTION_ROLE_CHANGED, $this->statement(
            $db,
            'SELECT action FROM audit_log'
        )->fetchColumn());
    }

    public function testAdminControllerRendersOrderStatusHistoryForTheSelectedOrder(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedUser($db, 2, 'gestionnaire');
        $db->exec(
            "INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays)
             VALUES (1, 1, 'Rue Test', 'Lyon', '69000', 'France')"
        );
        $db->exec(
            "INSERT INTO commande (id, user_id, adresse_id, total, statut)
             VALUES (1, 1, 1, 100, 'En attente')"
        );
        (new OrderStatusHistoryModel($db))->record(1, null, 'En attente', 1);
        $request = new \stdClass();
        $request->query = new Collection(['id' => '1']);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/admin-order', $this->callback(static function (array $data): bool {
                return $data['order']['reference'] === '#CMD-001'
                    && $data['statusHistory'][0]['nouveau_statut'] === 'En attente';
            }));

        (new AdminController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession('admin'),
            $db
        ))->orderDetails();
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(object $request): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'render', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);
        return $app;
    }

    /**
     * @return Session&MockObject
     */
    private function createSession(string $role = 'utilisateur'): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) use ($role) {
            if ($key === 'auth_user') {
                return ['id' => 1, 'name' => 'Compte test', 'role' => $role];
            }
            if ($key === 'csrf_token') {
                return 'valid-token';
            }
            return null;
        });
        return $session;
    }
}
