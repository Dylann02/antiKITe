<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\ProductService;
use flight\database\SimplePdo;
use PDO;
use PHPUnit\Framework\TestCase;

class ProductServiceTest extends TestCase
{
    public function testListsOnlyActiveProductsWithTheirCategory(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE categorie (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec(
            'CREATE TABLE produit (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                description TEXT,
                image TEXT,
                urlimage TEXT,
                prix DECIMAL(10, 2) NOT NULL,
                stock INTEGER NOT NULL,
                epoque TEXT,
                etat TEXT,
                categorie_id INTEGER NOT NULL,
                actif BOOLEAN NOT NULL
            )'
        );
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);
        $db->runQuery(
            'INSERT INTO produit (id, nom, description, urlimage, prix, stock, epoque, etat, categorie_id, actif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [3, 'Pendule', 'Une pendule ancienne', 'assets/images/pendule.webp', 125.5, 2, 'XVIIIe', 'Bon état', 1, 1]
        );
        $db->runQuery(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif) VALUES (?, ?, ?, ?, ?, ?)',
            [4, 'Produit masqué', 90, 1, 1, 0]
        );

        $this->assertSame([[
            'id' => 3,
            'name' => 'Pendule',
            'description' => 'Une pendule ancienne',
            'image' => null,
            'urlimage' => 'assets/images/pendule.webp',
            'price' => 125.5,
            'stock' => 2,
            'epoque' => 'XVIIIe',
            'etat' => 'Bon état',
            'category' => 'Horlogerie',
        ]], (new ProductService($db))->getActiveProducts());
    }

    public function testRejectsImageUrlsOutsidePublicProductImageDirectory(): void
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE categorie (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec(
            'CREATE TABLE produit (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                description TEXT,
                image TEXT,
                urlimage TEXT,
                prix DECIMAL(10, 2) NOT NULL,
                stock INTEGER NOT NULL,
                epoque TEXT,
                etat TEXT,
                categorie_id INTEGER NOT NULL,
                actif BOOLEAN NOT NULL
            )'
        );
        $db->runQuery('INSERT INTO categorie (id, libelle) VALUES (?, ?)', [1, 'Horlogerie']);
        $db->runQuery(
            'INSERT INTO produit (id, nom, urlimage, prix, stock, categorie_id, actif)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [3, 'Pendule', '../secret.jpg', 10, 1, 1, 1]
        );

        $products = (new ProductService($db))->getActiveProducts();
        $this->assertNull($products[0]['urlimage']);
    }
}
