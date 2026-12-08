<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ShopPagesController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PDO;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ShopPagesControllerTest extends TestCase
{
    public function testPageActionsRenderViewsUsingModels(): void
    {
        $db = $this->createDatabase();
        $request = new \stdClass();
        $request->data = new Collection();
        $app = $this->createApp($request);
        $rendered = [];
        $app->method('render')->willReturnCallback(
            static function (string $template, array $data) use (&$rendered): void {
                $rendered[$template] = $data;
            }
        );
        $session = $this->createSession();

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );
        $controller->catalogue();
        $controller->basket();
        $controller->manager();
        $controller->admin();

        $this->assertSame(['shop/catalogue', 'shop/basket', 'shop/manager', 'shop/admin'], array_keys($rendered));
        $this->assertSame([], $rendered['shop/catalogue']['products']);
        $this->assertSame([
            'basketId' => null,
            'items' => [],
            'itemCount' => 0,
            'subtotal' => 0.0,
            'shippingCost' => 0.0,
            'total' => 0.0,
            'address' => null,
        ], array_intersect_key($rendered['shop/basket'], array_flip([
            'basketId',
            'items',
            'itemCount',
            'subtotal',
            'shippingCost',
            'total',
            'address',
        ])));
        $this->assertSame(0, $rendered['shop/manager']['pendingCount']);
        $this->assertSame([], $rendered['shop/manager']['recentOrders']);
        $this->assertSame([], $rendered['shop/manager']['categories']);
        $this->assertSame(0, $rendered['shop/admin']['metrics']['orderCount']);
        $this->assertSame([], $rendered['shop/admin']['recentOrders']);
        $this->assertSame([], $rendered['shop/admin']['categorySales']);
    }

    public function testAdminPageLoadsLiveMetricsOrdersAndCategorySalesFromSqlite(): void
    {
        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO users (id, nom, prenom) VALUES (?, ?, ?)', [1, 'Martin', 'Claire']);
        $db->runQuery('INSERT INTO users (id, nom, prenom) VALUES (?, ?, ?)', [2, 'Durand', 'Marc']);
        $db->runQuery(
            'INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 1, 'Rue Test', 'Lyon', '69000', 'France']
        );
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [2, 'Mobilier']);
        $db->runQuery(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [1, 'Montre', 50, 1, 1, 1, 2]
        );
        $db->runQuery(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [2, 'Table', 200, 4, 2, 1, 2]
        );
        $db->runQuery(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [3, 'Lampe inactive', 100, 1, 1, 0, 2]
        );
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut, gestionnaire_id) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 1, 1, 1084, 'En attente', null]
        );
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut, gestionnaire_id) VALUES (?, ?, ?, ?, ?, ?)',
            [2, 1, 1, 185, 'Validée', 2]
        );
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut, gestionnaire_id) VALUES (?, ?, ?, ?, ?, ?)',
            [3, 1, 1, 285, 'Expédiée', 2]
        );
        $db->runQuery(
            'INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?)',
            [1, 1, 1, 999]
        );
        $db->runQuery(
            'INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?)',
            [2, 1, 2, 50]
        );
        $db->runQuery(
            'INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire) VALUES (?, ?, ?, ?)',
            [3, 2, 1, 200]
        );

        $request = new \stdClass();
        $request->data = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/admin', $this->callback(static function (array $data): bool {
                $latestOrder = $data['recentOrders'][0] ?? [];
                return $data['metrics']['revenue'] === 470.0
                    && $data['metrics']['orderCount'] === 3
                    && $data['metrics']['pendingCount'] === 1
                    && $data['metrics']['validatedCount'] === 1
                    && $data['metrics']['shippedCount'] === 1
                    && $data['metrics']['activeProductCount'] === 2
                    && $data['metrics']['categoryCount'] === 2
                    && $data['metrics']['uniquePieceCount'] === 1
                    && $latestOrder['reference'] === '#CMD-003'
                    && $latestOrder['customer'] === 'Claire Martin'
                    && $latestOrder['manager'] === 'Marc Durand'
                    && $latestOrder['city'] === 'Lyon'
                    && $data['categorySales'][0]['name'] === 'Mobilier'
                    && $data['categorySales'][0]['revenue'] === 200.0;
            }));

        (new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(['id' => 7, 'name' => 'Admin', 'role' => 'admin']),
            $db
        ))->admin();
    }

    public function testManagerPageLoadsCountsAndRecentOrdersFromDatabase(): void
    {
        $db = $this->createDatabase();
        $this->seedManagerRecords($db);
        $request = new \stdClass();
        $request->data = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/manager', $this->callback(static function (array $data): bool {
                $pendingOrder = $data['recentOrders'][1] ?? [];
                return $data['pendingCount'] === 1
                    && $data['validatedCount'] === 1
                    && $data['shippedCount'] === 0
                    && $pendingOrder['reference'] === '#CMD-001'
                    && $pendingOrder['customer'] === 'Claire Delacroix'
                    && $pendingOrder['city'] === 'Paris'
                    && $pendingOrder['canValidate'] === true
                    && $data['categories'] === [['id' => 1, 'libelle' => 'Horlogerie']];
            }));

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $this->createSession(),
            $db
        );
        $controller->manager();
    }

    public function testAddToBasketRequiresCsrfAndRedirectsAfterAdding(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'product_id' => '1',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');

        $session = $this->createSession(['id' => 1, 'name' => 'Compte test', 'role' => 'utilisateur']);
        $db = $this->createDatabase();
        $db->runQuery(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [1, 'Pendule', 10, 2, 1, 1, 1]
        );

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );
        $controller->addToBasket();

        $this->assertSame(1, (int) $db->fetchField('SELECT quantite FROM detail_panier WHERE produit_id = ?', [1]));
    }

    public function testSaveAddressStoresDeliveryAddressForAuthenticatedUser(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'rue' => '14 rue de Turenne',
            'code_postal' => '75004',
            'ville' => 'Paris',
            'pays' => 'France',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $session = $this->createSession();
        $session->expects($this->once())->method('set')->with(
            'address_flash',
            'Votre adresse de livraison a été enregistrée.'
        );
        $db = $this->createDatabase();

        (new ShopPagesController($app, new Config(['app' => ['base_url' => '/']]), $session, $db))->saveAddress();

        $address = $db->fetchRow('SELECT user_id, rue, code_postal, ville, pays FROM adresse');
        $this->assertNotNull($address);
        $this->assertSame([
            'user_id' => 7,
            'rue' => '14 rue de Turenne',
            'code_postal' => '75004',
            'ville' => 'Paris',
            'pays' => 'France',
        ], $address->getData());
    }

    public function testPlaceOrderCreatesPendingOrderAndClearsBasket(): void
    {
        $request = new \stdClass();
        $request->data = new Collection(['csrf_token' => 'valid-token']);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $session = $this->createSession();
        $session->expects($this->once())->method('set')->with(
            'order_flash',
            'Votre commande a été envoyée au gestionnaire pour validation.'
        );

        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (?, ?, ?, ?, ?, ?)', [1, 7, 'Rue Test', 'Paris', '75001', 'France']);
        $db->runQuery('INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)', [1, 'Pendule', 25, 3, 1, 1, 7]);
        $db->runQuery('INSERT INTO panier (id, user_id) VALUES (?, ?)', [1, 7]);
        $db->runQuery('INSERT INTO detail_panier (panier_id, produit_id, quantite) VALUES (?, ?, ?)', [1, 1, 2]);

        (new ShopPagesController($app, new Config(['app' => ['base_url' => '/']]), $session, $db))->placeOrder();

        $order = $db->fetchRow('SELECT user_id, adresse_id, total, statut FROM commande');
        $this->assertNotNull($order);
        $orderData = $order->getData();
        $this->assertSame(7, (int) $orderData['user_id']);
        $this->assertSame(1, (int) $orderData['adresse_id']);
        $this->assertSame(135.0, (float) $orderData['total']);
        $this->assertSame('En attente', $orderData['statut']);
        $this->assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM detail_commande'));
        $this->assertSame(25.0, (float) $db->fetchField('SELECT prix_unitaire FROM detail_commande'));
        $this->assertSame(1, (int) $db->fetchField('SELECT stock FROM produit WHERE id = 1'));
        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM detail_panier'));
    }

    public function testCreateProductPersistsValidatedManagerInput(): void
    {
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
        $session = $this->createSession(['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire']);
        $session->expects($this->once())
            ->method('set')
            ->with('manager_flash', 'L’antiquité a été ajoutée à l’inventaire.');

        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);
        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );

        $controller->createProduct();

        $product = $db->fetchRow(
            'SELECT nom, description, prix, stock, epoque, etat, categorie_id, actif, created_by FROM produit'
        );
        $this->assertNotNull($product);
        $this->assertSame([
            'nom' => 'Pendule ancienne',
            'description' => 'Mouvement révisé',
            'prix' => 125.5,
            'stock' => 2,
            'epoque' => 'XVIIIe',
            'etat' => 'Bon état',
            'categorie_id' => 1,
            'actif' => 1,
            'created_by' => 7,
        ], $product->getData());
    }

    public function testCreateProductRejectsInvalidCsrfTokenWithoutWriting(): void
    {
        $request = new Request();
        $request->data = new Collection([
            'csrf_token' => 'invalid-token',
            'nom' => 'Pendule ancienne',
            'categorie_id' => '1',
            'prix' => '125.50',
            'stock' => '2',
        ]);
        $request->files = new Collection();
        $app = $this->createApp($request);
        $app->expects($this->once())->method('halt')->with(400, 'Jeton de sécurité invalide.');
        $app->expects($this->never())->method('redirect');
        $session = $this->createSession(['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire']);
        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );
        $controller->createProduct();

        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM produit'));
    }

    public function testCreateProductRejectsFailedImageUploadWithoutWriting(): void
    {
        $request = new Request();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'nom' => 'Pendule ancienne',
            'categorie_id' => '1',
            'prix' => '125.50',
            'stock' => '2',
        ]);
        $request->files = new Collection([
            'image' => [
                'name' => 'image.png',
                'type' => 'image/png',
                'size' => 6 * 1024 * 1024,
                'tmp_name' => '',
                'error' => UPLOAD_ERR_INI_SIZE,
            ],
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('shop/manager', $this->callback(static function (array $data): bool {
                return $data['errorMessage'] === 'Le téléversement de l’image a échoué. Réessayez.';
            }));
        $app->expects($this->never())->method('redirect');
        $session = $this->createSession(['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire']);
        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );
        $controller->createProduct();

        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM produit'));
    }

    public function testProductModelPersistsTheUploadedImagePath(): void
    {
        $db = $this->createDatabase();
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);

        (new \App\Model\Product($db))->createForManager(
            'Pendule ancienne',
            1,
            null,
            null,
            125.5,
            1,
            null,
            7,
            'assets/images/products/0123456789abcdef0123456789abcdef.jpg'
        );

        $this->assertSame(
            'assets/images/products/0123456789abcdef0123456789abcdef.jpg',
            $db->fetchField('SELECT urlimage FROM produit')
        );
    }

    public function testValidateOrderUpdatesItsStatusAndManager(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'order_id' => '1',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/gestionnaire');
        $session = $this->createSession(['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire']);
        $session->expects($this->once())->method('set')->with('manager_flash', 'La commande a été validée.');

        $db = $this->createDatabase();
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut) VALUES (?, ?, ?, ?, ?)',
            [1, 2, 3, 125.5, 'En attente']
        );
        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $db
        );

        $controller->validateOrder();

        $order = $db->fetchRow('SELECT statut, gestionnaire_id, date_validation FROM commande WHERE id = 1');
        $this->assertNotNull($order);
        $orderData = $order->getData();
        $this->assertSame('Validée', $orderData['statut']);
        $this->assertSame(7, (int) $orderData['gestionnaire_id']);
        $this->assertNotEmpty($orderData['date_validation']);
    }

    public function testShipOrderMovesValidatedOrderToShipped(): void
    {
        $request = new \stdClass();
        $request->data = new Collection(['csrf_token' => 'valid-token', 'order_id' => '1']);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/gestionnaire');
        $session = $this->createSession(['id' => 7, 'name' => 'Gestionnaire', 'role' => 'gestionnaire']);
        $session->expects($this->once())->method('set')->with(
            'manager_flash',
            'La commande a été marquée comme expédiée.'
        );
        $db = $this->createDatabase();
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut) VALUES (?, ?, ?, ?, ?)',
            [1, 2, 3, 125.5, 'Validée']
        );

        (new ShopPagesController($app, new Config(['app' => ['base_url' => '/']]), $session, $db))->shipOrder();

        $this->assertSame('Expédiée', $db->fetchField('SELECT statut FROM commande WHERE id = 1'));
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
     * @param array<string,mixed>|null $authUser
     * @return Session&MockObject
     */
    private function createSession(?array $authUser = ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur']): Session
    {
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) use ($authUser) {
            if ($key === 'auth_user') {
                return $authUser;
            }
            if ($key === 'csrf_token') {
                return 'valid-token';
            }
            return null;
        });
        return $session;
    }

    private function createDatabase(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nom TEXT NOT NULL,
            prenom TEXT NOT NULL,
            email TEXT,
            password_hash TEXT,
            role_id INTEGER,
            telephone TEXT
        )');
        $db->exec('CREATE TABLE adresse (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            rue TEXT NOT NULL,
            ville TEXT NOT NULL,
            code_postal TEXT NOT NULL,
            pays TEXT NOT NULL
        )');
        $db->exec('CREATE TABLE categorie (id INTEGER PRIMARY KEY AUTOINCREMENT, libelle TEXT NOT NULL)');
        $db->exec('CREATE TABLE produit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nom TEXT NOT NULL,
            description TEXT,
            image TEXT,
            urlimage TEXT,
            epoque TEXT,
            etat TEXT,
            prix DECIMAL NOT NULL,
            stock INTEGER NOT NULL,
            categorie_id INTEGER NOT NULL,
            actif BOOLEAN NOT NULL DEFAULT 1,
            created_by INTEGER NOT NULL,
            created_at TEXT
        )');
        $db->exec('CREATE TABLE panier (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
        $db->exec('CREATE TABLE detail_panier (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            panier_id INTEGER NOT NULL,
            produit_id INTEGER NOT NULL,
            quantite INTEGER NOT NULL DEFAULT 1,
            UNIQUE (panier_id, produit_id)
        )');
        $db->exec('CREATE TABLE commande (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            adresse_id INTEGER NOT NULL,
            total DECIMAL NOT NULL,
            statut TEXT NOT NULL,
            date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
            gestionnaire_id INTEGER,
            date_validation DATETIME
        )');
        $db->exec('CREATE TABLE detail_commande (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            commande_id INTEGER NOT NULL,
            produit_id INTEGER NOT NULL,
            quantite INTEGER NOT NULL,
            prix_unitaire DECIMAL NOT NULL
        )');

        return $db;
    }

    private function seedManagerRecords(SimplePdo $db): void
    {
        $db->runQuery('INSERT INTO users (id, nom, prenom) VALUES (?, ?, ?)', [1, 'Delacroix', 'Claire']);
        $db->runQuery(
            'INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 1, 'Rue de Paris', 'Paris', '75001', 'France']
        );
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut) VALUES (?, ?, ?, ?, ?)',
            [1, 1, 1, 125.5, 'En attente']
        );
        $db->runQuery(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut) VALUES (?, ?, ?, ?, ?)',
            [2, 1, 1, 200, 'Validée']
        );
    }
}
