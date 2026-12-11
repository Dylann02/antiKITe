<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\AdminDashboardModel;
use App\Model\AdresseModel;
use App\Model\AuditLogModel;
use App\Model\CommandeModel;
use App\Model\PanierModel;
use App\Model\ProduitModel;
use App\Model\OrderStatusHistoryModel;
use App\Model\UserModel;
use DomainException;
use flight\database\SimplePdo;
use PDO;
use Tests\Support\DatabaseTestCase;

class ModelsTest extends DatabaseTestCase
{
    public function testAdresseModelCreatesOnlyOneAddressPerUser(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $model = new AdresseModel($db);
        $model->createForUser(1, '14 rue de Turenne', 'Paris', '75004', 'France');

        $address = $model->findAllByUser(1);
        $this->assertCount(1, $address);
        $this->assertSame('Paris', $address[0]['ville']);

        $this->expectException(DomainException::class);
        $model->createForUser(1, 'Autre rue', 'Lyon', '69000', 'France');
    }

    public function testUserAndProductModelsReadExpectedRows(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'visiteur', 'visiteur@example.test');
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (1, 'Horlogerie')");
        $insert = $db->prepare(
            'INSERT INTO produit (id, nom, prix, stock, epoque, categorie_id, actif, created_by)
             VALUES (1, :nom, 12.5, 2, :epoque, 1, 1, 1)'
        );
        $insert->execute(['nom' => 'Pendule', 'epoque' => 'XVIIIe']);
        $db->exec(
            "INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by)
             VALUES (2, 'Masqué', 10, 1, 1, 0, 1)"
        );

        $this->assertSame([
            'id' => 1,
            'name' => 'Compte Visiteur',
            'email' => 'visiteur@example.test',
            'role' => 'visiteur',
        ], (new UserModel($db))->authenticate(' VISITEUR@example.test ', 'test'));
        $this->assertNull((new UserModel($db))->authenticate('visiteur@example.test', 'wrong'));
        $this->assertSame([[
            'id' => 1,
            'name' => 'Pendule',
            'description' => null,
            'image' => null,
            'urlimage' => null,
            'price' => 12.5,
            'stock' => 2,
            'epoque' => 'XVIIIe',
            'etat' => null,
            'category' => 'Horlogerie',
        ]], (new ProduitModel($db))->activeForCatalogue());
    }

    public function testUserModelRegistersWithUserRoleAndHashedPassword(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'admin');
        $this->seedUser($db, 2, 'utilisateur');
        $users = new UserModel($db);

        $this->assertTrue($users->createForRegistration('Nina', 'Martin', 'Nina@Example.test', 'secret123'));
        $this->assertFalse($users->createForRegistration('Nina', 'Martin', 'nina@example.test', 'secret123'));

        $registered = $this->statement(
            $db,
            "SELECT users.nom, users.prenom, users.email, users.password_hash, role.libelle
             FROM users INNER JOIN role ON role.id = users.role_id WHERE LOWER(users.email) = 'nina@example.test'"
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($registered);
        $this->assertSame('Nina', $registered['prenom']);
        $this->assertSame('Martin', $registered['nom']);
        $this->assertSame('nina@example.test', $registered['email']);
        $this->assertSame('utilisateur', $registered['libelle']);
        $this->assertNotSame('secret123', $registered['password_hash']);
        $this->assertTrue(password_verify('secret123', $registered['password_hash']));
    }

    public function testUserModelReadsAndUpdatesProfileWithoutAllowingDuplicateEmail(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'premier@example.test');
        $this->seedUser($db, 2, 'utilisateur', 'second@example.test');
        $users = new UserModel($db);

        $profile = $users->findProfileById(1);
        $this->assertNotNull($profile);
        $this->assertSame('premier@example.test', $profile['email']);
        $this->assertTrue($users->updateProfile(1, 'Nina', 'Martin', 'nina@example.test', '0600000000'));
        $this->assertFalse($users->updateProfile(1, 'Nina', 'Martin', 'second@example.test', null));
        $this->assertNull($users->findProfileById(999));

        $updated = $users->findProfileById(1);
        $this->assertNotNull($updated);
        $this->assertSame('Nina', $updated['prenom']);
        $this->assertSame('Martin', $updated['nom']);
        $this->assertSame('nina@example.test', $updated['email']);
        $this->assertSame('0600000000', $updated['telephone']);
    }

    public function testProductModelLoadsDetailsOnlyForActiveProducts(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule détaillée', 640.0, 2);
        $db->exec("UPDATE produit SET description = 'Mouvement révisé', epoque = 'XIXe', etat = 'Bon état' WHERE id = 1");
        $db->exec("INSERT INTO produit (id, nom, prix, stock, categorie_id, actif, created_by) VALUES (2, 'Archivée', 10, 0, 1, 0, 1)");

        $product = (new ProduitModel($db))->findActiveById(1);

        $this->assertIsArray($product);
        $this->assertSame('Pendule détaillée', $product['name']);
        $this->assertSame('Mouvement révisé', $product['description']);
        $this->assertSame('XIXe', $product['epoque']);
        $this->assertSame('Horlogerie', $product['category']);
        $this->assertNull((new ProduitModel($db))->findActiveById(2));
        $this->assertNull((new ProduitModel($db))->findActiveById(999));
    }

    public function testProductModelFiltersCatalogueByCategoryAndState(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 100.0, 2);
        $db->exec("UPDATE produit SET etat = 'À restaurer' WHERE id = 1");
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (2, 'Mobilier')");
        $db->exec(
            "INSERT INTO produit (id, nom, prix, stock, etat, categorie_id, actif, created_by)
             VALUES (2, 'Commode', 250, 1, 'Bon état', 2, 1, 1)"
        );
        $db->exec(
            "INSERT INTO produit (id, nom, prix, stock, etat, categorie_id, actif, created_by)
             VALUES (3, 'Masquée', 50, 1, 'Bon état', 2, 0, 1)"
        );

        $products = new ProduitModel($db);

        $this->assertSame([2], array_column($products->activeForCatalogue(2, 'Bon état'), 'id'));
        $this->assertSame([1], array_column($products->activeForCatalogue(null, 'À restaurer'), 'id'));
        $this->assertSame(['Bon état', 'À restaurer'], $products->statesForCatalogue());
    }

    public function testProductModelUpdatesProductAndKeepsExistingImageWhenNoReplacementIsProvided(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 50.0, 3);
        $db->exec("UPDATE produit SET urlimage = 'assets/images/products/original.jpg' WHERE id = 1");
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (2, 'Mobilier')");

        $updated = (new ProduitModel($db))->updateForManager(
            1,
            'Pendule restaurée',
            2,
            'XIXe',
            'Bon état',
            75.5,
            2,
            'Mouvement révisé',
            null
        );

        $this->assertTrue($updated);
        $product = $this->statement(
            $db,
            'SELECT nom, categorie_id, epoque, etat, prix, stock, description, urlimage FROM produit WHERE id = 1'
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'nom' => 'Pendule restaurée',
            'categorie_id' => 2,
            'epoque' => 'XIXe',
            'etat' => 'Bon état',
            'prix' => 75.5,
            'stock' => 2,
            'description' => 'Mouvement révisé',
            'urlimage' => 'assets/images/products/original.jpg',
        ], $product);
    }

    public function testProductModelDeletesUnorderedProductAndRemovesItFromBaskets(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedUser($db, 2, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 50.0, 3);
        $db->exec('INSERT INTO panier (id, user_id) VALUES (1, 1)');
        $db->exec('INSERT INTO detail_panier (panier_id, produit_id, quantite) VALUES (1, 1, 1)');

        $result = (new ProduitModel($db))->deleteForManager(1, 2);

        $this->assertSame('deleted', $result);
        $this->assertSame(0, (int) $this->statement($db, 'SELECT COUNT(*) FROM produit WHERE id = 1')->fetchColumn());
        $this->assertSame(0, (int) $this->statement($db, 'SELECT COUNT(*) FROM detail_panier WHERE produit_id = 1')->fetchColumn());
        $audit = $this->statement($db, 'SELECT action, actor_user_id, product_id, product_name FROM audit_log')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'action' => AuditLogModel::ACTION_PRODUCT_DELETED,
            'actor_user_id' => 2,
            'product_id' => null,
            'product_name' => 'Pendule',
        ], $audit);
    }

    public function testProductModelArchivesProductReferencedByOrderHistory(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedUser($db, 2, 'gestionnaire');
        $this->seedProduct($db, 1, 'Pendule', 50.0, 3);
        $db->exec("INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (1, 1, 'Rue Test', 'Lyon', '69000', 'France')");
        $db->exec("INSERT INTO commande (id, user_id, adresse_id, total, statut) VALUES (1, 1, 1, 135, 'Expédiée')");
        $db->exec('INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire) VALUES (1, 1, 1, 50)');

        $result = (new ProduitModel($db))->deleteForManager(1, 2);

        $this->assertSame('archived', $result);
        $this->assertSame(0, (int) $this->statement($db, 'SELECT actif FROM produit WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int) $this->statement($db, 'SELECT COUNT(*) FROM detail_commande WHERE produit_id = 1')->fetchColumn());
        $this->assertSame(
            AuditLogModel::ACTION_PRODUCT_ARCHIVED,
            $this->statement($db, 'SELECT action FROM audit_log')->fetchColumn()
        );
    }

    public function testPanierModelEnforcesStockAndReturnsUserSummary(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'utilisateur@example.test');
        $this->seedProduct($db, 1, 'Pendule', 25.0, 2);
        $db->exec(
            "INSERT INTO adresse (user_id, rue, ville, code_postal, pays)
             VALUES (1, 'Rue Test', 'Paris', '75001', 'France')"
        );

        $panier = new PanierModel($db);
        $panier->addProduct(1, 1);
        $panier->addProduct(1, 1);
        try {
            $panier->addProduct(1, 1);
            $this->fail('Adding more than the available stock should fail.');
        } catch (DomainException $e) {
            $this->assertSame('La quantité demandée dépasse le stock disponible.', $e->getMessage());
        }

        $summary = $panier->pageDataForUser(1);
        $this->assertSame(2, $summary['itemCount']);
        $this->assertSame(50.0, $summary['subtotal']);
        $this->assertSame(135.0, $summary['total']);
        $this->assertIsArray($summary['address']);
        $this->assertSame('Paris', $summary['address']['ville']);
        $this->assertSame(2, $summary['items'][0]['quantity']);

        $panier->removeProduct(999, 1);
        $this->assertSame(2, $panier->pageDataForUser(1)['items'][0]['quantity']);
    }

    public function testCommandeModelCreatesOrderAndUpdatesStockAtomically(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'utilisateur@example.test');
        $this->seedUser($db, 2, 'gestionnaire', 'gestionnaire@example.test');
        $this->seedProduct($db, 1, 'Pendule', 25.0, 3);
        $db->exec(
            "INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays)
             VALUES (1, 1, 'Rue Test', 'Paris', '75001', 'France')"
        );

        $panier = new PanierModel($db);
        $panier->addProduct(1, 1);
        $panier->addProduct(1, 1);
        $orderId = (new CommandeModel($db))->placeFromPanier(1);

        $order = $this->statement(
            $db,
            'SELECT user_id, adresse_id, total, statut FROM commande WHERE id = ' . $orderId
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($order);
        $this->assertSame(1, (int) $order['user_id']);
        $this->assertSame(1, (int) $order['adresse_id']);
        $this->assertSame(135.0, (float) $order['total']);
        $this->assertSame(CommandeModel::STATUS_PENDING, $order['statut']);
        $this->assertSame(1, (int) $this->statement($db, 'SELECT COUNT(*) FROM detail_commande')->fetchColumn());
        $this->assertSame(1, (int) $this->statement($db, 'SELECT stock FROM produit WHERE id = 1')->fetchColumn());
        $this->assertSame(0, (int) $this->statement($db, 'SELECT COUNT(*) FROM detail_panier')->fetchColumn());
        $this->assertSame([[
            'id' => 1,
            'ancien_statut' => null,
            'nouveau_statut' => CommandeModel::STATUS_PENDING,
            'user_id' => 1,
            'user_name' => 'Compte Utilisateur',
            'date_changement' => $this->statement(
                $db,
                'SELECT date_changement FROM historique_statut_commande WHERE commande_id = ' . $orderId
            )->fetchColumn(),
        ]], (new OrderStatusHistoryModel($db))->findAllByOrder($orderId));

        $this->assertTrue((new CommandeModel($db))->validateForManager($orderId, 2));
        $this->assertSame(
            CommandeModel::STATUS_VALIDATED,
            $this->statement($db, 'SELECT statut FROM commande WHERE id = ' . $orderId)->fetchColumn()
        );
        $this->assertTrue((new CommandeModel($db))->shipForManager($orderId, 2));

        $history = (new OrderStatusHistoryModel($db))->findAllByOrder($orderId);
        $this->assertSame([
            [null, CommandeModel::STATUS_PENDING, 1],
            [CommandeModel::STATUS_PENDING, CommandeModel::STATUS_VALIDATED, 2],
            [CommandeModel::STATUS_VALIDATED, CommandeModel::STATUS_SHIPPED, 2],
        ], array_map(static function (array $event): array {
            return [$event['ancien_statut'], $event['nouveau_statut'], $event['user_id']];
        }, $history));
        $orderDetails = (new CommandeModel($db))->findByIdForAdmin($orderId);
        $this->assertNotNull($orderDetails);
        $this->assertSame('#CMD-' . str_pad((string) $orderId, 3, '0', STR_PAD_LEFT), $orderDetails['reference']);
        $this->assertSame('Compte Utilisateur', $orderDetails['customer']);
        $this->assertSame('Compte Gestionnaire', $orderDetails['manager']);
    }

    public function testCommandeModelRejectsForbiddenStatusTransitionWithoutHistoryEntry(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur');
        $this->seedUser($db, 2, 'gestionnaire');
        $db->exec("INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays) VALUES (1, 1, 'Rue Test', 'Lyon', '69000', 'France')");
        $db->exec(
            "INSERT INTO commande (id, user_id, adresse_id, total, statut)
             VALUES (1, 1, 1, 100, 'En attente')"
        );

        try {
            (new CommandeModel($db))->shipForManager(1, 2);
            $this->fail('A pending order must not be shipped.');
        } catch (DomainException $e) {
            $this->assertSame('Seules les commandes validées peuvent être expédiées.', $e->getMessage());
        }

        $this->assertSame(CommandeModel::STATUS_PENDING, $this->statement(
            $db,
            'SELECT statut FROM commande WHERE id = 1'
        )->fetchColumn());
        $this->assertSame(0, (int) $this->statement(
            $db,
            'SELECT COUNT(*) FROM historique_statut_commande'
        )->fetchColumn());
    }

    public function testAdminDashboardModelReportsLiveOrderAndProductMetrics(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'utilisateur@example.test');
        $this->seedUser($db, 2, 'gestionnaire', 'gestionnaire@example.test');
        $db->exec("INSERT INTO categorie (id, libelle) VALUES (1, 'Horlogerie')");
        $this->seedProduct($db, 1, 'Pendule', 50.0, 1);
        $db->exec(
            "INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays)
             VALUES (1, 1, 'Rue Test', 'Lyon', '69000', 'France')"
        );
        $db->exec(
            "INSERT INTO commande (id, user_id, adresse_id, total, statut, gestionnaire_id)
             VALUES (1, 1, 1, 135, 'Validée', 2)"
        );
        $db->exec(
            'INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire)
             VALUES (1, 1, 1, 50)'
        );

        $overview = (new AdminDashboardModel($db))->getOverview();
        $this->assertSame(135.0, $overview['metrics']['revenue']);
        $this->assertSame(1, $overview['metrics']['validatedCount']);
        $this->assertSame(1, $overview['metrics']['activeProductCount']);
        $this->assertSame('Horlogerie', $overview['categorySales'][0]['name']);
        $this->assertSame(100, $overview['categorySales'][0]['percentage']);
    }

    public function testFailedLoginAuditStoresOnlyAnOptionalAccountReference(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'utilisateur', 'known@example.test');
        $audit = new AuditLogModel($db);

        $audit->recordFailedLogin('KNOWN@example.test');
        $audit->recordFailedLogin('unknown@example.test');

        $entries = $this->statement(
            $db,
            'SELECT action, actor_user_id, target_user_id, product_id, product_name, old_role, new_role
             FROM audit_log ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame([
            [
                'action' => AuditLogModel::ACTION_FAILED_LOGIN,
                'actor_user_id' => null,
                'target_user_id' => 1,
                'product_id' => null,
                'product_name' => null,
                'old_role' => null,
                'new_role' => null,
            ],
            [
                'action' => AuditLogModel::ACTION_FAILED_LOGIN,
                'actor_user_id' => null,
                'target_user_id' => null,
                'product_id' => null,
                'product_name' => null,
                'old_role' => null,
                'new_role' => null,
            ],
        ], $entries);
        $this->assertStringNotContainsString('known@example.test', json_encode($entries) ?: '');
    }

    public function testChangingUserRoleIsAtomicAndAuditedOnlyWhenRoleChanges(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'admin');
        $this->seedUser($db, 2, 'utilisateur');
        $this->seedUser($db, 3, 'gestionnaire');
        $roleId = $db->prepare('SELECT id FROM role WHERE libelle = :role');
        $roleId->execute(['role' => 'gestionnaire']);
        $managerRoleId = (int) $roleId->fetchColumn();
        $users = new UserModel($db);

        $this->assertTrue($users->changeRole(2, $managerRoleId, 1));
        $this->assertFalse($users->changeRole(2, $managerRoleId, 1));
        $this->assertSame(
            'gestionnaire',
            $this->statement(
                $db,
                'SELECT role.libelle FROM users JOIN role ON role.id = users.role_id WHERE users.id = 2'
            )->fetchColumn()
        );
        $this->assertSame([
            'action' => AuditLogModel::ACTION_ROLE_CHANGED,
            'actor_user_id' => 1,
            'target_user_id' => 2,
            'old_role' => 'utilisateur',
            'new_role' => 'gestionnaire',
        ], $this->statement(
            $db,
            'SELECT action, actor_user_id, target_user_id, old_role, new_role FROM audit_log'
        )->fetch(PDO::FETCH_ASSOC));
        $this->assertSame(1, (int) $this->statement($db, 'SELECT COUNT(*) FROM audit_log')->fetchColumn());
    }

    public function testAuditLogFiltersAndPaginatesEntries(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'admin');
        $this->seedUser($db, 2, 'utilisateur');
        $audit = new AuditLogModel($db);
        for ($i = 0; $i < 21; $i++) {
            $audit->recordRoleChange(1, 2, 'utilisateur', 'gestionnaire');
        }
        $audit->recordFailedLogin('missing@example.test');

        $page = $audit->findPage(
            AuditLogModel::ACTION_ROLE_CHANGED,
            2,
            date('Y-m-d'),
            date('Y-m-d'),
            2,
            20
        );

        $this->assertSame(21, $page['total']);
        $this->assertSame(2, $page['page']);
        $this->assertSame(2, $page['pageCount']);
        $this->assertCount(1, $page['entries']);
        $this->assertSame('Compte Admin', $page['entries'][0]['actor_name']);
        $this->assertSame('Compte Utilisateur', $page['entries'][0]['target_name']);
    }

    public function testAdminHardDeleteIsAuditedInTheSameOperation(): void
    {
        $db = $this->createDatabase();
        $this->seedUser($db, 1, 'admin');
        $this->seedProduct($db, 1, 'Vase ancien', 80.0, 1);

        $this->assertTrue((new ProduitModel($db))->hardDelete(1, 1));
        $entry = $this->statement(
            $db,
            'SELECT action, actor_user_id, product_id, product_name FROM audit_log'
        )->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([
            'action' => AuditLogModel::ACTION_PRODUCT_DELETED,
            'actor_user_id' => 1,
            'product_id' => null,
            'product_name' => 'Vase ancien',
        ], $entry);
    }

}
