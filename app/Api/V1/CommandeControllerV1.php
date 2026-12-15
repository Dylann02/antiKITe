<?php

declare(strict_types=1);

namespace App\Api\V1;

use App\Api\CommandeController;

class CommandeControllerV1 extends CommandeController
{
    public function lister(): void
    {
        $this->listerCommandes();
    }

    /**
     * @param mixed $id
     */
    public function lire($id): void
    {
        $this->lireCommande($id);
    }

    public function creer(): void
    {
        $this->creerCommande();
    }

    /**
     * @param mixed $id
     */
    public function modifier($id): void
    {
        $this->modifierCommande($id);
    }

    /**
     * @param mixed $id
     */
    public function supprimer($id): void
    {
        $this->supprimerCommande($id);
    }

    protected function cheminRessource(int $id): string
    {
        return "/api/v1/commandes/$id";
    }

    /**
     * @param array{id:int,date_commande:string,statut:string,total:float} $commande
     * @return array<string,mixed>
     */
    protected function presenter(array $commande): array
    {
        return CommandePresenterV1::presenter($commande);
    }
}
