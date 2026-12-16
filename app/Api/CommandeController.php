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

    abstract protected function cheminRessource(int $id): string;

    /**
     * @return array<string,mixed>|null
     */
    protected function lireCorpsJson(): ?array
    {
        $data = json_decode((string) $this->app->request()->getBody(), true);

        return is_array($data) ? $data : null;
    }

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

    /**
     * @param mixed $data
     * @return int|null identifiant utilisateur résolu, ou null si refusé
     */
    protected function resoudreUtilisateur($data): ?int
    {
        $userId = filter_var(
            is_array($data) ? ($data['user_id'] ?? null) : null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($userId !== false && $userId !== null) {
            return $this->commandes->utilisateurExiste((int) $userId)
                ? (int) $userId
                : -1;
        }

        $client = is_array($data) ? ($data['client'] ?? null) : null;
        if (is_string($client) && $client !== '') {
            $trouve = $this->commandes->trouverUserIdParClient($client);
            return $trouve ?? $this->commandes->creerClientPourApi($client);
        }

        return null;
    }

    /**
     * @param array<string,mixed> $data
     * @return int|null identifiant d'adresse résolu, ou null si refusé
     */
    protected function resoudreAdresse(array $data, int $userId): ?int
    {
        $adresseId = filter_var(
            $data['adresse_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($adresseId !== false && $adresseId !== null) {
            return $this->commandes->adresseExiste((int) $adresseId)
                ? (int) $adresseId
                : -1;
        }

        return $this->commandes->adresseDeLivraisonPourApi($userId);
    }

    protected function creerCommande(): void
    {
        $data = $this->lireCorpsJson();
        if ($data === null) {
            Reponse::requeteInvalide($this->app, 'Corps JSON invalide.');
            return;
        }

        // Règle de gestion commune (modèle) : POST et le formulaire web partagent la même validation.
        $message = CommandeModel::messageValidation($data);
        if ($message !== '') {
            Reponse::requeteInvalide($this->app, $message);
            return;
        }

        $montantBrut = $data['montant'] ?? ($data['total'] ?? null);
        $statut = CommandeModel::normaliserStatut(
            (string) ($data['statut'] ?? CommandeModel::STATUS_PENDING)
        );
        if ($statut === null) {
            Reponse::requeteInvalide($this->app, 'statut : valeur non autorisée');
            return;
        }

        $dateCommande = null;
        if (array_key_exists('date_cmd', $data)) {
            $timestamp = strtotime((string) $data['date_cmd']);
            $dateCommande = $timestamp === false
                ? null
                : date('Y-m-d H:i:s', $timestamp);
        }

        try {
            $userId = $this->resoudreUtilisateur($data);
            if ($userId === null) {
                Reponse::requeteInvalide($this->app, 'Champ client (ou user_id) requis.');
                return;
            }
            if ($userId === -1) {
                Reponse::requeteInvalide($this->app, 'Client inconnu.');
                return;
            }

            $adresseId = $this->resoudreAdresse($data, $userId);
            if ($adresseId === null || $adresseId === -1) {
                Reponse::requeteInvalide($this->app, 'Adresse de livraison inconnu.');
                return;
            }

            $commande = $this->commandes->creerPourApi(
                $userId,
                $adresseId,
                (float) $montantBrut,
                $statut,
                $dateCommande
            );
            Reponse::cree(
                $this->app,
                ['data' => $this->presenter($commande)],
                $this->cheminRessource($commande['id'])
            );
        } catch (PDOException $exception) {
            $this->reportWriteFailure($exception);
        } catch (RuntimeException $exception) {
            $this->reportWriteFailure($exception);
        }
    }

    /**
     * @param mixed $id
     */
    protected function modifierCommande($id): void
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

        $data = $this->lireCorpsJson();
        if ($data === null) {
            Reponse::requeteInvalide($this->app, 'Corps JSON invalide.');
            return;
        }

        try {
            $actuel = $this->commandes->etatActuelPourApi((int) $orderId);
            if ($actuel === null) {
                Reponse::introuvable($this->app, 'Commande introuvable.');
                return;
            }

            // Même règle que POST : on valide l’état cible complet (existant + modifications).
            $cible = [
                'client' => array_key_exists('client', $data) && is_string($data['client'])
                    ? $data['client']
                    : $actuel['client'],
                'montant' => array_key_exists('montant', $data) || array_key_exists('total', $data)
                    ? ($data['montant'] ?? ($data['total'] ?? null))
                    : $actuel['total'],
                'statut' => array_key_exists('statut', $data)
                    ? $data['statut']
                    : $actuel['statut'],
                'date_cmd' => array_key_exists('date_cmd', $data)
                    ? $data['date_cmd']
                    : substr($actuel['date'], 0, 10),
            ];
            $message = CommandeModel::messageValidation($cible);
            if ($message !== '') {
                Reponse::requeteInvalide($this->app, $message);
                return;
            }

            $statut = null;
            if (array_key_exists('statut', $data)) {
                $statut = CommandeModel::normaliserStatut((string) $data['statut']);
                if ($statut === null) {
                    Reponse::requeteInvalide($this->app, 'statut : valeur non autorisée');
                    return;
                }
            }

            $total = null;
            if (array_key_exists('montant', $data) || array_key_exists('total', $data)) {
                $totalBrut = $data['montant'] ?? ($data['total'] ?? null);
                if (!is_numeric($totalBrut)) {
                    Reponse::requeteInvalide($this->app, 'montant : entier positif attendu');
                    return;
                }
                $total = (float) $totalBrut;
            }

            $dateCommande = null;
            if (array_key_exists('date_cmd', $data)) {
                $timestamp = strtotime((string) $data['date_cmd']);
                $dateCommande = $timestamp === false
                    ? null
                    : date('Y-m-d H:i:s', $timestamp);
            }

            $userId = null;
            if (array_key_exists('client', $data) || array_key_exists('user_id', $data)) {
                $userId = $this->resoudreUtilisateur($data);
                if ($userId === null) {
                    Reponse::requeteInvalide($this->app, 'Champ client (ou user_id) requis.');
                    return;
                }
                if ($userId === -1) {
                    Reponse::requeteInvalide($this->app, 'Client inconnu.');
                    return;
                }
            }

            if ($statut === null && $total === null && $dateCommande === null && $userId === null) {
                Reponse::requeteInvalide(
                    $this->app,
                    'Aucun champ modifiable fourni (client, montant, statut, date_cmd).'
                );
                return;
            }

            $commande = $this->commandes->mettreAJourPourApi(
                (int) $orderId,
                $statut,
                $total,
                $dateCommande,
                $userId
            );
            if ($commande === null) {
                Reponse::introuvable($this->app, 'Commande introuvable.');
                return;
            }

            Reponse::succes($this->app, ['data' => $this->presenter($commande)]);
        } catch (PDOException $exception) {
            $this->reportWriteFailure($exception);
        } catch (RuntimeException $exception) {
            $this->reportWriteFailure($exception);
        }
    }

    /**
     * @param mixed $id
     */
    protected function supprimerCommande($id): void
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
            if (!$this->commandes->supprimerPourApi((int) $orderId)) {
                Reponse::introuvable($this->app, 'Commande introuvable.');
                return;
            }

            Reponse::sansContenu($this->app);
        } catch (PDOException $exception) {
            $this->reportWriteFailure($exception);
        } catch (RuntimeException $exception) {
            $this->reportWriteFailure($exception);
        }
    }

    public function methodeNonAutorisee(): void
    {
        Reponse::methodeNonAutorisee($this->app, 'GET, POST');
    }

    public function methodeNonAutoriseeDetail(): void
    {
        Reponse::methodeNonAutorisee($this->app, 'GET, PUT, DELETE');
    }

    private function reportReadFailure(RuntimeException $exception): void
    {
        error_log('Commande API read failed: ' . get_class($exception));
        Reponse::erreurInterne($this->app);
    }

    private function reportWriteFailure(RuntimeException $exception): void
    {
        error_log('Commande API write failed: ' . get_class($exception));
        Reponse::erreurInterne($this->app);
    }
}
