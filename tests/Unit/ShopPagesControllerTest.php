<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ShopPagesController;
use App\Utils\BasketService;
use App\Utils\Config;
use App\Utils\ProductService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDO;
use PHPUnit\Framework\TestCase;

class ShopPagesControllerTest extends TestCase
{
    public function testPageActionsRenderTheirStaticViews(): void
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();

        $app->expects($this->exactly(4))
            ->method('render')
            ->withConsecutive(
                ['shop/catalogue', $this->viewData('catalogue', ['products' => []])],
                ['shop/basket', $this->viewData('panier', [
                    'basketId' => null,
                    'items' => [],
                    'itemCount' => 0,
                    'subtotal' => 0.0,
                    'address' => null,
                    'shippingCost' => 0.0,
                    'total' => 0.0,
                ])],
                ['shop/manager', $this->viewData('gestionnaire')],
                ['shop/admin', $this->viewData('admin')]
            );

        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'auth_user'
                ? ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur']
                : 'token';
        });

        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                telephone TEXT
            )'
        );
        $db->exec(
            'CREATE TABLE adresse (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL,
                rue TEXT NOT NULL,
                ville TEXT NOT NULL,
                code_postal TEXT NOT NULL,
                pays TEXT NOT NULL
            )'
        );
        $db->exec('CREATE TABLE categorie (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec('CREATE TABLE panier (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL)');
        $db->exec('CREATE TABLE produit (
            id INTEGER PRIMARY KEY,
            nom TEXT NOT NULL,
            description TEXT,
            image TEXT,
            urlimage TEXT,
            epoque TEXT,
            etat TEXT,
            prix DECIMAL NOT NULL,
            stock INTEGER NOT NULL,
            actif BOOLEAN NOT NULL,
            categorie_id INTEGER NOT NULL
        )');
        $db->exec(
            'CREATE TABLE detail_panier (
                id INTEGER PRIMARY KEY,
                panier_id INTEGER NOT NULL,
                produit_id INTEGER NOT NULL,
                quantite INTEGER NOT NULL
            )'
        );
        $basket = new BasketService($db);

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            $basket,
            new ProductService($db)
        );
        $controller->catalogue();
        $controller->basket();
        $controller->manager();
        $controller->admin();
    }

    /**
     * @param array<string,mixed> $pageData
     * @return array<string,mixed>
     */
    private function viewData(string $currentPage, array $pageData = []): array
    {
        return array_merge([
            'baseUrl' => '/',
            'authUser' => ['id' => 7, 'name' => 'Compte test', 'role' => 'utilisateur'],
            'csrfToken' => 'token',
            'currentPage' => $currentPage,
        ], $pageData);
    }

    public function testAddToBasketRequiresCsrfAndRedirectsAfterAdding(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'csrf_token' => 'valid-token',
            'product_id' => '1',
        ]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects($this->once())->method('redirect')->with('/panier');
        $app->expects($this->never())->method('halt');

        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'auth_user'
                ? ['id' => 1, 'name' => 'Compte test', 'role' => 'utilisateur']
                : 'valid-token';
        });

        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE panier (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, updated_at TEXT)');
        $db->exec(
            'CREATE TABLE produit (id INTEGER PRIMARY KEY, stock INTEGER NOT NULL, actif BOOLEAN NOT NULL)'
        );
        $db->exec('CREATE TABLE detail_panier (id INTEGER PRIMARY KEY AUTOINCREMENT, panier_id INTEGER, produit_id INTEGER, quantite INTEGER)');
        $db->runQuery('INSERT INTO produit (id, stock, actif) VALUES (?, ?, ?)', [1, 2, 1]);

        $controller = new ShopPagesController(
            $app,
            new Config(['app' => ['base_url' => '/']]),
            $session,
            new BasketService($db),
            new ProductService($db)
        );
        $controller->addToBasket();

        $this->assertSame(1, (int) $db->fetchField('SELECT quantite FROM detail_panier WHERE produit_id = ?', [1]));
    }
}
