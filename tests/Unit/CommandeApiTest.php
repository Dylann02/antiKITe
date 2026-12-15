<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\V1\CommandeControllerV1;
use App\Api\V1\CommandePresenterV1;
use App\Model\CommandeModel;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use PDO;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CommandeApiTest extends TestCase
{
    public function testCommandeModelListsOnlyApiFieldsInDescendingOrderAndFindsById(): void
    {
        $db = $this->createOrderDatabase();
        $this->insertOrder($db, 1, 'En attente', 15.5);
        $this->insertOrder($db, 2, 'Validée', 40.0);

        $model = new CommandeModel($db);

        $this->assertSame([
            [
                'id' => 2,
                'date_commande' => '2026-12-01 10:00:00',
                'statut' => 'Validée',
                'total' => 40.0,
            ],
            [
                'id' => 1,
                'date_commande' => '2026-12-01 10:00:00',
                'statut' => 'En attente',
                'total' => 15.5,
            ],
        ], $model->lister());
        $this->assertNull($model->findByIdForApi(99));
        $this->assertSame([
            'id' => 1,
            'date_commande' => '2026-12-01 10:00:00',
            'statut' => 'En attente',
            'total' => 15.5,
        ], $model->findByIdForApi(1));
    }

    public function testPresentersKeepVersionedShapesAndExcludePrivateOrderColumns(): void
    {
        $order = [
            'id' => 7,
            'date_commande' => '2026-12-01 10:00:00',
            'statut' => 'En attente',
            'total' => 15.5,
        ];

        $this->assertSame([
            'id' => 7,
            'date' => '2026-12-01 10:00:00',
            'status' => 'En attente',
            'total' => 15.5,
        ], CommandePresenterV1::presenter($order));
    }

    public function testV1ListingReturnsTheV1JsonRepresentation(): void
    {
        $db = $this->createOrderDatabase();
        $this->insertOrder($db, 3, 'En attente', 27.25);
        $order = [
            'id' => 3,
            'date' => '2026-12-01 10:00:00',
            'status' => 'En attente',
            'total' => 27.25,
        ];

        $v1App = $this->createApp();
        $v1App->expects($this->once())
            ->method('json')
            ->with(['data' => [$order]], 200);
        (new CommandeControllerV1($v1App, $db))->lister();
    }

    public function testEmptyOrderListReturnsAnEmptyJsonDataArray(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('json')
            ->with(['data' => []], 200);

        (new CommandeControllerV1($app, $db))->lister();
    }

    public function testMissingOrderReturnsJsonNotFound(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'Commande introuvable.',
                ],
            ], 404);

        $db = $this->createOrderDatabase();
        (new CommandeControllerV1($app, $db))->lire('99');
    }

    public function testExistingOrderCanBeReadWithoutAuthentication(): void
    {
        $db = $this->createOrderDatabase();
        $this->insertOrder($db, 4, 'Validée', 63.75);
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('json')
            ->with([
                'data' => [
                    'id' => 4,
                    'date' => '2026-12-01 10:00:00',
                    'status' => 'Validée',
                    'total' => 63.75,
                ],
            ], 200);

        (new CommandeControllerV1($app, $db))->lire('4');
    }

    public function testInvalidOrderIdReturnsJsonBadRequest(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Identifiant de commande invalide.',
                ],
            ], 400);

        $db = $this->createOrderDatabase();
        (new CommandeControllerV1($app, $db))->lire('1-invalid');
    }

    public function testApiAllowsRequestsWithoutAuthentication(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('json')
            ->with(['data' => []], 200);

        (new CommandeControllerV1($app, $db))->lister();
    }

    public function testCreateOrderReturns201WithLocationHeaderAndPersistedRow(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);

        $response = $this->createResponse();
        $response->expects($this->once())
            ->method('header')
            ->with('Location', '/api/v1/commandes/1');

        $app = $this->createApp(
            '{"client":"John","montant":15000,"statut":"en_attente","date_cmd":"2026-12-15"}',
            $response
        );
        $captured = null;
        $app->expects($this->once())
            ->method('json')
            ->with(
                $this->callback(
                    static function ($body) use (&$captured): bool {
                        $captured = $body;

                        return true;
                    }
                ),
                201
            );

        (new CommandeControllerV1($app, $db))->creer();

        $data = is_array($captured) ? ($captured['data'] ?? null) : null;
        $this->assertIsArray($data);
        $this->assertSame(1, $data['id']);
        $this->assertSame('En attente', $data['status']);
        $this->assertSame(15000.0, $data['total']);
        $this->assertSame('2026-12-15 00:00:00', $data['date']);
    }

    public function testCreateOrderWithoutStatutOrDateUsesPendingStatusAndNow(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);

        $app = $this->createApp('{"client":"John","montant":10}');
        $captured = null;
        $app->expects($this->once())
            ->method('json')
            ->with(
                $this->callback(
                    static function ($body) use (&$captured): bool {
                        $captured = $body;

                        return true;
                    }
                ),
                201
            );

        (new CommandeControllerV1($app, $db))->creer();

        $data = is_array($captured) ? ($captured['data'] ?? null) : null;
        $this->assertIsArray($data);
        $this->assertSame('En attente', $data['status']);
        $this->assertSame(10.0, $data['total']);
        $this->assertNotSame('', $data['date']);
    }

    public function testCreateOrderForUnknownClientCreatesClientAndAddressRows(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);

        $app = $this->createApp(
            '{"client":"Rakoto","montant":15000,"statut":"payee","date_cmd":"2026-12-15"}'
        );
        $captured = null;
        $app->expects($this->once())
            ->method('json')
            ->with(
                $this->callback(
                    static function ($body) use (&$captured): bool {
                        $captured = $body;

                        return true;
                    }
                ),
                201
            );

        (new CommandeControllerV1($app, $db))->creer();

        $data = is_array($captured) ? ($captured['data'] ?? null) : null;
        $this->assertIsArray($data);
        $this->assertSame('Validée', $data['status']);
        $this->assertSame(15000.0, $data['total']);
        $this->assertSame('2026-12-15 00:00:00', $data['date']);
        $this->assertSame(2, $this->countRows($db, 'SELECT COUNT(*) FROM users'));
        $this->assertSame(2, $this->countRows($db, 'SELECT COUNT(*) FROM adresse'));
    }

    public function testCreateOrderWithInvalidJsonBodyReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"client":');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Corps JSON invalide.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithEmptyBodyReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Corps JSON invalide.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithoutClientReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"montant":10}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Champ client (ou user_id) requis.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithMissingMontantReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"client":"John"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Champ montant requis et numérique positif.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithInvalidStatutReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $app = $this->createApp('{"client":"John","montant":10,"statut":"annulee"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Statut de commande invalide.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithInvalidDateCmdReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"client":"John","montant":10,"date_cmd":"pas-une-date"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Champ date_cmd attendu au format date (AAAA-MM-JJ).',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithUnknownUserIdReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"user_id":9,"montant":10}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Client inconnu.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testCreateOrderWithUnknownAddressReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $app = $this->createApp('{"client":"John","montant":10,"adresse_id":9}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Adresse de livraison inconnu.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->creer();
    }

    public function testUpdateOrderReturns200WithUpdatedRepresentation(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $this->insertOrder($db, 5, 'En attente', 15.5);

        $app = $this->createApp(
            '{"client":"Rakoto","montant":18000,"statut":"payee","date_cmd":"2026-12-15"}'
        );
        $app->expects($this->once())
            ->method('json')
            ->with([
                'data' => [
                    'id' => 5,
                    'date' => '2026-12-15 00:00:00',
                    'status' => 'Validée',
                    'total' => 18000.0,
                ],
            ], 200);

        (new CommandeControllerV1($app, $db))->modifier('5');
    }

    public function testUpdateOrderWritesStatusHistory(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $this->insertOrder($db, 5, 'En attente', 15.5);

        $app = $this->createApp('{"statut":"payee"}');
        $app->method('json');
        (new CommandeControllerV1($app, $db))->modifier('5');

        $this->assertSame(1, $this->countRows($db, 'SELECT COUNT(*) FROM historique_statut_commande'));
    }

    public function testUpdateMissingOrderReturns404(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $app = $this->createApp('{"statut":"payee"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'Commande introuvable.',
                ],
            ], 404);

        (new CommandeControllerV1($app, $db))->modifier('99');
    }

    public function testUpdateOrderWithoutModifiableFieldsReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"foo":"bar"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Aucun champ modifiable fourni (client, montant, statut, date_cmd).',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->modifier('1');
    }

    public function testUpdateOrderWithInvalidMontantReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"montant":"abc"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Champ montant numérique positif attendu.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->modifier('1');
    }

    public function testUpdateOrderWithInvalidDateCmdReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"montant":10,"date_cmd":"15/12/2026"}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Champ date_cmd attendu au format date (AAAA-MM-JJ).',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->modifier('1');
    }

    public function testUpdateOrderWithInvalidIdentifierReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('{"montant":10}');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Identifiant de commande invalide.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->modifier('abc');
    }

    public function testDeleteExistingOrderReturns204AndRemovesRowAndChildren(): void
    {
        $db = $this->createOrderDatabase();
        $this->seedReferences($db);
        $this->insertOrder($db, 6, 'En attente', 12.0);
        $this->insertOrderChildRows($db, 6);

        $response = $this->createResponse();
        $response->expects($this->once())->method('status')->with(204);

        $app = $this->createApp('', $response);
        $app->expects($this->never())->method('json');

        (new CommandeControllerV1($app, $db))->supprimer('6');

        $this->assertSame(0, $this->countRows($db, 'SELECT COUNT(*) FROM commande'));
        $this->assertSame(0, $this->countRows($db, 'SELECT COUNT(*) FROM detail_commande'));
        $this->assertSame(
            0,
            $this->countRows($db, 'SELECT COUNT(*) FROM historique_statut_commande')
        );
    }

    public function testDeleteMissingOrderReturns404(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'Commande introuvable.',
                ],
            ], 404);

        (new CommandeControllerV1($app, $db))->supprimer('99');
    }

    public function testDeleteOrderWithInvalidIdentifierReturns400(): void
    {
        $db = $this->createOrderDatabase();
        $app = $this->createApp('');
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'bad_request',
                    'message' => 'Identifiant de commande invalide.',
                ],
            ], 400);

        (new CommandeControllerV1($app, $db))->supprimer('abc');
    }

    public function testMethodNotAllowedOnCollectionAdvertisesGetAndPost(): void
    {
        $db = $this->createOrderDatabase();
        $response = $this->createResponse();
        $response->expects($this->once())
            ->method('header')
            ->with('Allow', 'GET, POST');

        $app = $this->createApp('', $response);
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'method_not_allowed',
                    'message' => 'Méthode HTTP non autorisée.',
                ],
            ], 405);

        (new CommandeControllerV1($app, $db))->methodeNonAutorisee();
    }

    public function testMethodNotAllowedOnDetailAdvertisesGetPutAndDelete(): void
    {
        $db = $this->createOrderDatabase();
        $response = $this->createResponse();
        $response->expects($this->once())
            ->method('header')
            ->with('Allow', 'GET, PUT, DELETE');

        $app = $this->createApp('', $response);
        $app->expects($this->once())
            ->method('json')
            ->with([
                'error' => [
                    'code' => 'method_not_allowed',
                    'message' => 'Méthode HTTP non autorisée.',
                ],
            ], 405);

        (new CommandeControllerV1($app, $db))->methodeNonAutoriseeDetail();
    }

    private function createOrderDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE role (
                id INTEGER PRIMARY KEY,
                libelle TEXT
            );
            CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                nom TEXT,
                prenom TEXT,
                email TEXT,
                password_hash TEXT,
                role_id INTEGER
            );
            CREATE TABLE adresse (
                id INTEGER PRIMARY KEY,
                user_id INTEGER,
                rue TEXT,
                ville TEXT,
                code_postal TEXT,
                pays TEXT
            );
            CREATE TABLE commande (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL,
                adresse_id INTEGER NOT NULL,
                total DECIMAL(10, 2) NOT NULL,
                statut TEXT NOT NULL,
                date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
                gestionnaire_id INTEGER,
                date_validation DATETIME
            );
            CREATE TABLE detail_commande (
                id INTEGER PRIMARY KEY,
                commande_id INTEGER,
                produit_id INTEGER,
                quantite INTEGER,
                prix_unitaire REAL
            );
            CREATE TABLE historique_statut_commande (
                id INTEGER PRIMARY KEY,
                commande_id INTEGER,
                ancien_statut TEXT,
                nouveau_statut TEXT,
                user_id INTEGER,
                date_changement TEXT
            )'
        );

        return $db;
    }

    private function countRows(PDO $db, string $sql): int
    {
        $stmt = $db->query($sql);
        if ($stmt === false) {
            self::fail('The test database query failed.');
        }

        return (int) $stmt->fetchColumn();
    }

    private function seedReferences(PDO $db): void
    {
        $db->exec(
            "INSERT INTO role (id, libelle) VALUES (1, 'Utilisateur');
             INSERT INTO users (id, nom, prenom, email, password_hash, role_id)
             VALUES (1, 'Doe', 'John', 'john@example.test', 'hash', 1);
             INSERT INTO adresse (id, user_id, rue, ville, code_postal, pays)
             VALUES (1, 1, '1 rue de la Paix', 'Paris', '75001', 'France');"
        );
    }

    private function insertOrderChildRows(PDO $db, int $orderId): void
    {
        $db->exec(
            "INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire)
             VALUES ($orderId, 1, 2, 7.25);
             INSERT INTO historique_statut_commande
                (commande_id, ancien_statut, nouveau_statut, user_id, date_changement)
             VALUES ($orderId, NULL, 'En attente', 1, '2026-12-01 10:00:00');"
        );
    }

    /**
     * @return Response&MockObject
     */
    private function createResponse(): Response
    {
        return $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['header', 'status'])
            ->getMock();
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(string $body = '', ?Response $response = null): Engine
    {
        $request = $this->getMockBuilder(Request::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getBody'])
            ->getMock();
        $request->method('getBody')->willReturn($body);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['json', 'request', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response ?? $this->createResponse());

        return $app;
    }

    private function insertOrder(PDO $db, int $id, string $status, float $total): void
    {
        $stmt = $db->prepare(
            'INSERT INTO commande (id, user_id, adresse_id, total, statut, date_commande)
             VALUES (:id, 1, 1, :total, :status, :date)'
        );
        $stmt->execute([
            'id' => $id,
            'total' => $total,
            'status' => $status,
            'date' => '2026-12-01 10:00:00',
        ]);
    }
}
