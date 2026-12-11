<?php

declare(strict_types=1);

namespace Tests\Support;

use flight\database\SimplePdo;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected function createDatabase(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec(
            'PRAGMA foreign_keys = ON;
            CREATE TABLE role (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                libelle TEXT NOT NULL UNIQUE
            );
            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                telephone TEXT,
                role_id INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (role_id) REFERENCES role(id)
            );
            CREATE TABLE adresse (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                rue TEXT NOT NULL,
                ville TEXT NOT NULL,
                code_postal TEXT NOT NULL,
                pays TEXT NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id)
            );
            CREATE TABLE categorie (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                libelle TEXT NOT NULL
            );
            CREATE TABLE produit (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                description TEXT,
                image TEXT,
                urlimage TEXT,
                prix DECIMAL(10, 2) NOT NULL,
                stock INTEGER NOT NULL DEFAULT 0,
                epoque TEXT,
                etat TEXT,
                categorie_id INTEGER NOT NULL,
                actif BOOLEAN NOT NULL DEFAULT 1,
                created_by INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                deleted_at DATETIME,
                FOREIGN KEY (categorie_id) REFERENCES categorie(id),
                FOREIGN KEY (created_by) REFERENCES users(id)
            );
            CREATE TABLE panier (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL UNIQUE,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id)
            );
            CREATE TABLE detail_panier (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                panier_id INTEGER NOT NULL,
                produit_id INTEGER NOT NULL,
                quantite INTEGER NOT NULL DEFAULT 1,
                UNIQUE (panier_id, produit_id),
                FOREIGN KEY (panier_id) REFERENCES panier(id),
                FOREIGN KEY (produit_id) REFERENCES produit(id)
            );
            CREATE TABLE commande (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                adresse_id INTEGER NOT NULL,
                total DECIMAL(10, 2) NOT NULL,
                statut TEXT NOT NULL,
                date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
                gestionnaire_id INTEGER,
                date_validation DATETIME,
                FOREIGN KEY (user_id) REFERENCES users(id),
                FOREIGN KEY (adresse_id) REFERENCES adresse(id),
                FOREIGN KEY (gestionnaire_id) REFERENCES users(id)
            );
            CREATE TABLE detail_commande (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                commande_id INTEGER NOT NULL,
                produit_id INTEGER NOT NULL,
                quantite INTEGER NOT NULL,
                prix_unitaire DECIMAL(10, 2) NOT NULL,
                FOREIGN KEY (commande_id) REFERENCES commande(id),
                FOREIGN KEY (produit_id) REFERENCES produit(id)
            );
            CREATE TABLE audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                action TEXT NOT NULL,
                actor_user_id INTEGER,
                target_user_id INTEGER,
                product_id INTEGER,
                product_name TEXT,
                old_role TEXT,
                new_role TEXT,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (product_id) REFERENCES produit(id) ON DELETE SET NULL
            );
            CREATE TABLE historique_statut_commande (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                commande_id INTEGER NOT NULL,
                ancien_statut TEXT,
                nouveau_statut TEXT NOT NULL,
                user_id INTEGER,
                date_changement DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (commande_id) REFERENCES commande(id) ON DELETE RESTRICT,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            );
            CREATE TABLE posts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                content TEXT,
                created_at DATETIME,
                updated_at DATETIME
            );'
        );

        return $db;
    }

    protected function seedUser(SimplePdo $db, int $id, string $role, string $email = ''): void
    {
        $roleInsert = $db->prepare('INSERT OR IGNORE INTO role (libelle) VALUES (:libelle)');
        $roleInsert->execute(['libelle' => $role]);
        $roleQuery = $db->prepare('SELECT id FROM role WHERE libelle = :libelle');
        $roleQuery->execute(['libelle' => $role]);
        $roleId = (int) $roleQuery->fetchColumn();

        $insert = $db->prepare(
            'INSERT INTO users (id, nom, prenom, email, password_hash, role_id)
             VALUES (:id, :nom, :prenom, :email, :password_hash, :role_id)'
        );
        $insert->execute([
            'id' => $id,
            'nom' => ucfirst($role),
            'prenom' => 'Compte',
            'email' => $email !== '' ? $email : $role . $id . '@example.test',
            'password_hash' => password_hash('test', PASSWORD_DEFAULT),
            'role_id' => $roleId,
        ]);
    }

    protected function seedProduct(SimplePdo $db, int $id, string $name, float $price, int $stock): void
    {
        $categoryInsert = $db->prepare('INSERT OR IGNORE INTO categorie (id, libelle) VALUES (1, :libelle)');
        $categoryInsert->execute(['libelle' => 'Horlogerie']);
        $insert = $db->prepare(
            'INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by)
             VALUES (:id, :nom, :prix, :stock, 1, 1, 1)'
        );
        $insert->execute(['id' => $id, 'nom' => $name, 'prix' => $price, 'stock' => $stock]);
    }

    protected function statement(SimplePdo $db, string $sql): PDOStatement
    {
        $stmt = $db->query($sql);
        if ($stmt === false) {
            self::fail('The test database query failed.');
        }

        return $stmt;
    }
}
