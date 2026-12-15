<?php

declare(strict_types=1);

namespace App\Api;

use App\Model\CommandeModel;
use PDO;
use PDOException;
use RuntimeException;
use flight\Engine;

abstract class CommandeController
{
    /** @var Engine */
    private $app;

    /** @var CommandeModel */
    private $commandes;

    public function __construct(Engine $app, PDO $db)
    {
        $this->app = $app;
        $this->commandes = new CommandeModel($db);
    }

    /**
     * @param array{id:int,date_commande:string,statut:string,total:float} $commande
     * @return array<string,mixed>
     */
    abstract protected function presenter(array $commande): array;

    protected function listerCommandes(): void
    {
        try {
            $data = [];
            foreach ($this->commandes->lister() as $commande) {
                $data[] = $this->presenter($commande);
            }

            Reponse::succes($this->app, ['data' => $data]);
        } catch (PDOException $exception) {
            $this->reportReadFailure($exception);
        } catch (RuntimeException $exception) {
            $this->reportReadFailure($exception);
        }
    }

    /**
     * @param mixed $id
     */
    protected function lireCommande($id): void
    {
        $orderId = filter_var(
            $id,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($orderId === false) {
            Reponse::requeteInvalide($this->app, 'Identifiant de commande invalide.');
            return;
        }

        try {
            $commande = $this->commandes->findByIdForApi((int) $orderId);
            if ($commande === null) {
                Reponse::introuvable($this->app, 'Commande introuvable.');
                return;
            }

            Reponse::succes($this->app, ['data' => $this->presenter($commande)]);
        } catch (PDOException $exception) {
            $this->reportReadFailure($exception);
        } catch (RuntimeException $exception) {
            $this->reportReadFailure($exception);
        }
    }

    public function methodeNonAutorisee(): void
    {
        Reponse::methodeNonAutorisee($this->app);
    }

    private function reportReadFailure(RuntimeException $exception): void
    {
        error_log('Commande API read failed: ' . get_class($exception));
        Reponse::erreurInterne($this->app);
    }
}
