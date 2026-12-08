<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\BasketService;
use DomainException;
use flight\database\SimplePdo;
use PDO;
use PHPUnit\Framework\TestCase;

class BasketServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                telephone TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE adresse (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL,
                rue TEXT NOT NULL,
                ville TEXT NOT NULL,
                code_postal TEXT NOT NULL,
                pays TEXT NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE panier (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL UNIQUE,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            'CREATE TABLE produit (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                epoque TEXT,
                urlimage TEXT,
                prix DECIMAL(10, 2) NOT NULL,
                stock INTEGER NOT NULL DEFAULT 0,
                actif BOOLEAN NOT NULL DEFAULT 1
            )'
        );
        $this->db->exec(
            'CREATE TABLE detail_panier (
                id INTEGER PRIMARY KEY,
                panier_id INTEGER NOT NULL,
                produit_id INTEGER NOT NULL,
                quantite INTEGER NOT NULL
            )'
        );

        $this->db->runQuery(
            'INSERT INTO users (id, nom, prenom, telephone) VALUES (?, ?, ?, ?)',
            [1, 'Delacroix', 'Claire', '+33 6 42 18 90 11']
        );
        $this->db->runQuery(
            'INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 1, '14 Rue de Turenne', 'Paris', '75004', 'France']
        );
        $this->db->runQuery('INSERT INTO panier (id, user_id) VALUES (?, ?)', [9, 1]);
        $this->db->runQuery(
            'INSERT INTO produit (id, nom, epoque, urlimage, prix, stock) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 'Pendule cartel Louis XV', 'XVIIIe', 'assets/images/pendule.jpg', 1850, 3]
        );
        $this->db->runQuery(
            'INSERT INTO produit (id, nom, epoque, urlimage, prix, stock) VALUES (?, ?, ?, ?, ?, ?)',
            [2, 'Lampe de bureau Art Déco', '1925', null, 640, 2]
        );
        $this->db->runQuery(
            'INSERT INTO detail_panier (id, panier_id, produit_id, quantite) VALUES (?, ?, ?, ?)',
            [1, 9, 1, 1]
        );
        $this->db->runQuery(
            'INSERT INTO detail_panier (id, panier_id, produit_id, quantite) VALUES (?, ?, ?, ?)',
            [2, 9, 2, 2]
        );
        $this->db->runQuery(
            'INSERT INTO users (id, nom, prenom, telephone) VALUES (?, ?, ?, ?)',
            [2, 'Autre', 'Compte', null]
        );
    }

    public function testGetForUserReturnsBasketItemsAndAddress(): void
    {
        $service = new BasketService($this->db);

        $this->assertSame([
            'basketId' => 9,
            'items' => [
                [
                    'productId' => 1,
                    'name' => 'Pendule cartel Louis XV',
                    'urlimage' => 'assets/images/pendule.jpg',
                    'epoque' => 'XVIIIe',
                    'quantity' => 1,
                    'unitPrice' => 1850.0,
                    'subtotal' => 1850.0,
                ],
                [
                    'productId' => 2,
                    'name' => 'Lampe de bureau Art Déco',
                    'urlimage' => null,
                    'epoque' => '1925',
                    'quantity' => 2,
                    'unitPrice' => 640.0,
                    'subtotal' => 1280.0,
                ],
            ],
            'itemCount' => 3,
            'subtotal' => 3130.0,
            'shippingCost' => 85.0,
            'total' => 3215.0,
            'address' => [
                'nom' => 'Delacroix',
                'prenom' => 'Claire',
                'telephone' => '+33 6 42 18 90 11',
                'rue' => '14 Rue de Turenne',
                'ville' => 'Paris',
                'code_postal' => '75004',
                'pays' => 'France',
            ],
        ], $service->getForUser(1));
    }

    public function testGetForUserWithNoBasketReturnsEmptySummary(): void
    {
        $service = new BasketService($this->db);

        $this->assertSame([
            'basketId' => null,
            'items' => [],
            'itemCount' => 0,
            'subtotal' => 0.0,
            'shippingCost' => 0.0,
            'total' => 0.0,
            'address' => null,
        ], $service->getForUser(2));
    }

    public function testAddItemCreatesBasketAndRespectsStock(): void
    {
        $service = new BasketService($this->db);

        $service->addItem(2, 1);
        $service->addItem(2, 1);

        $this->assertSame(2, (int) $this->db->fetchField(
            'SELECT detail_panier.quantite
             FROM detail_panier
             INNER JOIN panier ON panier.id = detail_panier.panier_id
             WHERE panier.user_id = ? AND detail_panier.produit_id = ?',
            [2, 1]
        ));

        $service->addItem(2, 1);
        try {
            $service->addItem(2, 1);
            $this->fail('Adding more than the available stock should fail.');
        } catch (DomainException $e) {
            $this->assertSame('La quantité demandée dépasse le stock disponible.', $e->getMessage());
        }

        $this->assertSame(3, (int) $this->db->fetchField(
            'SELECT detail_panier.quantite
             FROM detail_panier
             INNER JOIN panier ON panier.id = detail_panier.panier_id
             WHERE panier.user_id = ? AND detail_panier.produit_id = ?',
            [2, 1]
        ));
    }

    public function testUpdateAndRemoveItemOnlyAffectTheOwnersBasket(): void
    {
        $service = new BasketService($this->db);
        $service->setQuantity(1, 1, 2);

        $this->assertSame(2, (int) $this->db->fetchField(
            'SELECT quantite FROM detail_panier WHERE panier_id = ? AND produit_id = ?',
            [9, 1]
        ));

        $service->removeItem(2, 1);
        $this->assertSame(2, (int) $this->db->fetchField(
            'SELECT quantite FROM detail_panier WHERE panier_id = ? AND produit_id = ?',
            [9, 1]
        ));

        $service->removeItem(1, 1);
        $this->assertSame(0, (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM detail_panier WHERE panier_id = ? AND produit_id = ?',
            [9, 1]
        ));
    }
}
