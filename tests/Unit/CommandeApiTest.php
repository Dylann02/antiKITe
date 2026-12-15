<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\V1\CommandeControllerV1;
use App\Api\V1\CommandePresenterV1;
use App\Model\CommandeModel;
use flight\Engine;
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

    private function createOrderDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE commande (
                id INTEGER PRIMARY KEY,
                user_id INTEGER NOT NULL,
                adresse_id INTEGER NOT NULL,
                total DECIMAL(10, 2) NOT NULL,
                statut TEXT NOT NULL,
                date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
                gestionnaire_id INTEGER,
                date_validation DATETIME
            )'
        );

        return $db;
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

    /**
     * @return Engine&MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['json'])
            ->getMock();
    }
}
