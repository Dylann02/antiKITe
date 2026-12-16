<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

class CommandeModel
{
    public const STATUS_PENDING = 'En attente';
    public const STATUS_VALIDATED = 'Validée';
    public const STATUS_SHIPPED = 'Expédiée';

    private const SHIPPING_COST = 85.0;
    private const STATUTS_JETONS = [
        'en_attente' => self::STATUS_PENDING,
        'payee' => self::STATUS_VALIDATED,
        'expediee' => self::STATUS_SHIPPED,
    ];
    private const ALLOWED_TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_VALIDATED],
        self::STATUS_VALIDATED => [self::STATUS_SHIPPED],
        self::STATUS_SHIPPED => [],
    ];

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id:int,date_commande:string,statut:string,total:float}>
     */
    public function lister(): array
    {
        $stmt = $this->db->query(
            'SELECT id, date_commande, statut, total FROM commande ORDER BY id DESC'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les commandes.');
        }

        $orders = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $orders[] = $this->formatApiOrder($row);
        }

        return $orders;
    }

    /**
     * @return array{client:string,total:float,statut:string,date:string}|null
     */
    public function etatActuelPourApi(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT users.prenom, users.nom, commande.total, commande.statut, commande.date_commande
             FROM commande
             LEFT JOIN users ON users.id = commande.user_id
             WHERE commande.id = :id'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'client' => trim((string) ($row['prenom'] ?? '') . ' ' . (string) ($row['nom'] ?? '')),
            'total' => (float) $row['total'],
            'statut' => (string) $row['statut'],
            'date' => (string) $row['date_commande'],
        ];
    }

    /**
     * @return array{id:int,date_commande:string,statut:string,total:float}|null
     */
    public function findByIdForApi(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, date_commande, statut, total FROM commande WHERE id = :id'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return $this->formatApiOrder($row);
    }

    /**
     * @return list<string>
     */
    public static function statutsAutorises(): array
    {
        return [self::STATUS_PENDING, self::STATUS_VALIDATED, self::STATUS_SHIPPED];
    }

    public static function normaliserStatut(string $statut): ?string
    {
        if (in_array($statut, self::statutsAutorises(), true)) {
            return $statut;
        }

        return self::STATUTS_JETONS[$statut] ?? null;
    }

    /**
     * Règle de gestion commune aux commandes : appelée par l’API (POST/PUT)
     * et par le formulaire web avant toute écriture.
     *
     * @param array<string,mixed> $data
     * @return array<string,string> champ => message d’erreur
     */
    public static function valider(array $data): array
    {
        $erreurs = [];
        $client = $data['client'] ?? '';
        if (!is_string($client) || trim($client) === '') {
            $erreurs['client'] = 'obligatoire';
        }

        $montant = $data['montant'] ?? null;
        if (!is_numeric($montant) || (float) $montant < 0.0) {
            $erreurs['montant'] = 'entier positif attendu';
        }

        $statut = $data['statut'] ?? self::STATUS_PENDING;
        if (!is_string($statut) || trim($statut) === '' || self::normaliserStatut($statut) === null) {
            $erreurs['statut'] = 'valeur non autorisée';
        }

        $date = $data['date_cmd'] ?? null;
        if ($date !== null && $date !== '') {
            if (!is_string($date) || !self::dateEstValide($date)) {
                $erreurs['date_cmd'] = 'format AAAA-MM-JJ attendu';
            }
        }

        return $erreurs;
    }

    /**
     * Message d’erreur agrégé (« champ : message ; … ») ou chaîne vide si les données sont valides.
     *
     * @param array<string,mixed> $data
     */
    public static function messageValidation(array $data): string
    {
        $messages = [];
        foreach (self::valider($data) as $champ => $message) {
            $messages[] = $champ . ' : ' . $message;
        }

        return implode(' ; ', $messages);
    }

    private static function dateEstValide(string $date): bool
    {
        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $date) !== 1) {
            return false;
        }
        $timestamp = strtotime($date);

        return $timestamp !== false && date('Y-m-d', $timestamp) === $date;
    }

    public function utilisateurExiste(int $userId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function trouverUserIdParClient(string $client): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM users WHERE prenom = :client OR nom = :client OR email = :client
             ORDER BY id LIMIT 1'
        );
        $stmt->execute(['client' => $client]);
        $userId = $stmt->fetchColumn();

        return $userId === false ? null : (int) $userId;
    }

    public function creerClientPourApi(string $client): int
    {
        $this->db->beginTransaction();
        try {
            $roleStmt = $this->db->prepare('SELECT id FROM role WHERE libelle = :libelle');
            $roleStmt->execute(['libelle' => 'Utilisateur']);
            $roleId = $roleStmt->fetchColumn();
            if ($roleId === false || $roleId === null) {
                $anyRole = $this->db->query('SELECT MIN(id) FROM role');
                $roleId = $anyRole === false ? false : $anyRole->fetchColumn();
            }
            if ($roleId === false || $roleId === null) {
                throw new RuntimeException('Aucun rôle disponible pour créer le client.');
            }

            $email = 'client-'
                . preg_replace('/[^a-z0-9]+/i', '-', strtolower($client))
                . '-' . bin2hex(random_bytes(4))
                . '@commandes.api';
            $insertUser = $this->db->prepare(
                'INSERT INTO users (nom, prenom, email, password_hash, role_id)
                 VALUES (:nom, :prenom, :email, :password_hash, :role_id)'
            );
            $insertUser->execute([
                'nom' => $client,
                'prenom' => $client,
                'email' => $email,
                'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'role_id' => (int) $roleId,
            ]);
            $userId = (int) $this->db->lastInsertId();

            $insertAdresse = $this->db->prepare(
                'INSERT INTO adresse (user_id, rue, ville, code_postal, pays)
                 VALUES (:user_id, :rue, :ville, :code_postal, :pays)'
            );
            $insertAdresse->execute([
                'user_id' => $userId,
                'rue' => '',
                'ville' => '',
                'code_postal' => '',
                'pays' => '',
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $userId;
    }

    public function adresseDeLivraisonPourApi(int $userId): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM adresse WHERE user_id = :user_id ORDER BY id LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $adresseId = $stmt->fetchColumn();
        if ($adresseId !== false) {
            return (int) $adresseId;
        }

        $insert = $this->db->prepare(
            'INSERT INTO adresse (user_id, rue, ville, code_postal, pays)
             VALUES (:user_id, :rue, :ville, :code_postal, :pays)'
        );
        $insert->execute([
            'user_id' => $userId,
            'rue' => '',
            'ville' => '',
            'code_postal' => '',
            'pays' => '',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function adresseExiste(int $adresseId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM adresse WHERE id = :id');
        $stmt->execute(['id' => $adresseId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @return array{id:int,date_commande:string,statut:string,total:float}
     */
    public function creerPourApi(
        int $userId,
        int $adresseId,
        float $total,
        string $statut,
        ?string $dateCommande = null
    ): array {
        $insert = $this->db->prepare(
            'INSERT INTO commande (user_id, adresse_id, total, statut, date_commande)
             VALUES (:user_id, :adresse_id, :total, :statut, :date_commande)'
        );
        $insert->execute([
            'user_id' => $userId,
            'adresse_id' => $adresseId,
            'total' => $total,
            'statut' => $statut,
            'date_commande' => $dateCommande ?? date('Y-m-d H:i:s'),
        ]);

        $commandeId = (int) $this->db->lastInsertId();
        $commande = $this->findByIdForApi($commandeId);
        if ($commande === null) {
            throw new RuntimeException('Impossible de charger la commande créée.');
        }

        return $commande;
    }

    /**
     * @return array{id:int,date_commande:string,statut:string,total:float}|null
     */
    public function mettreAJourPourApi(
        int $orderId,
        ?string $statut,
        ?float $total,
        ?string $dateCommande = null,
        ?int $userId = null
    ): ?array {
        $commande = $this->findByIdForApi($orderId);
        if ($commande === null) {
            return null;
        }

        $ancienStatut = $commande['statut'];
        $nouveauStatut = $statut ?? $ancienStatut;

        $this->db->beginTransaction();
        try {
            $updates = ['statut = :statut'];
            $params = [
                'statut' => $nouveauStatut,
                'id' => $orderId,
            ];
            if ($total !== null) {
                $updates[] = 'total = :total';
                $params['total'] = $total;
            }
            if ($dateCommande !== null) {
                $updates[] = 'date_commande = :date_commande';
                $params['date_commande'] = $dateCommande;
            }
            if ($userId !== null) {
                $updates[] = 'user_id = :user_id';
                $params['user_id'] = $userId;
            }

            $stmt = $this->db->prepare(
                'UPDATE commande SET ' . implode(', ', $updates) . ' WHERE id = :id'
            );
            $stmt->execute($params);

            if ($nouveauStatut !== $ancienStatut) {
                (new OrderStatusHistoryModel($this->db))->record(
                    $orderId,
                    $ancienStatut,
                    $nouveauStatut,
                    $this->lireUserIdDeCommande($orderId)
                );
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $miseAJour = $this->findByIdForApi($orderId);
        if ($miseAJour === null) {
            throw new RuntimeException('Impossible de recharger la commande modifiée.');
        }

        return $miseAJour;
    }

    public function supprimerPourApi(int $orderId): bool
    {
        if ($this->findByIdForApi($orderId) === null) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $details = $this->db->prepare('DELETE FROM detail_commande WHERE commande_id = :id');
            $details->execute(['id' => $orderId]);
            $historique = $this->db->prepare(
                'DELETE FROM historique_statut_commande WHERE commande_id = :id'
            );
            $historique->execute(['id' => $orderId]);
            $commande = $this->db->prepare('DELETE FROM commande WHERE id = :id');
            $commande->execute(['id' => $orderId]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return true;
    }

    private function lireUserIdDeCommande(int $orderId): int
    {
        $stmt = $this->db->prepare('SELECT user_id FROM commande WHERE id = :id');
        $stmt->execute(['id' => $orderId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,date_commande:string,statut:string,total:float}
     */
    private function formatApiOrder(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'date_commande' => (string) $row['date_commande'],
            'statut' => (string) $row['statut'],
            'total' => (float) $row['total'],
        ];
    }

    /**
     * @return array{
     *     pendingCount:int,
     *     validatedCount:int,
     *     shippedCount:int,
     *     recentOrders:list<array{id:int,reference:string,customer:string,city:string,date:string,total:float,status:string,canValidate:bool,canShip:bool}>
     * }
     */
    public function managerOverview(): array
    {
        $countQuery = $this->db->query(
            'SELECT statut, COUNT(*) AS quantity FROM commande GROUP BY statut'
        );
        if ($countQuery === false) {
            throw new RuntimeException('Impossible de charger les statistiques de commandes.');
        }
        $counts = [
            self::STATUS_PENDING => 0,
            self::STATUS_VALIDATED => 0,
            self::STATUS_SHIPPED => 0,
        ];
        foreach ($countQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($counts[$row['statut']])) {
                $counts[$row['statut']] = (int) $row['quantity'];
            }
        }

        $query = $this->db->query(
            'SELECT commande.id, commande.date_commande, commande.statut, commande.total,
                client.prenom AS client_first_name, client.nom AS client_last_name, adresse.ville
             FROM commande
             LEFT JOIN users AS client ON client.id = commande.user_id
             LEFT JOIN adresse ON adresse.id = commande.adresse_id
             ORDER BY commande.id DESC
             LIMIT 5'
        );
        if ($query === false) {
            throw new RuntimeException('Impossible de charger les dernières commandes.');
        }
        $recentOrders = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dateValue = (string) ($row['date_commande'] ?? '');
            $timestamp = strtotime($dateValue);
            $status = (string) $row['statut'];
            $id = (int) $row['id'];
            $recentOrders[] = [
                'id' => $id,
                'reference' => '#CMD-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
                'customer' => trim(
                    (string) ($row['client_first_name'] ?? '') . ' ' . (string) ($row['client_last_name'] ?? '')
                ),
                'city' => (string) ($row['ville'] ?? ''),
                'date' => $timestamp === false ? $dateValue : date('d/m/Y', $timestamp),
                'total' => (float) $row['total'],
                'status' => $status,
                'canValidate' => $status === self::STATUS_PENDING,
                'canShip' => $status === self::STATUS_VALIDATED,
            ];
        }

        return [
            'pendingCount' => $counts[self::STATUS_PENDING],
            'validatedCount' => $counts[self::STATUS_VALIDATED],
            'shippedCount' => $counts[self::STATUS_SHIPPED],
            'recentOrders' => $recentOrders,
        ];
    }

    public function placeFromPanier(int $userId): int
    {
        $this->db->beginTransaction();
        try {
            $panierQuery = $this->db->prepare('SELECT id FROM panier WHERE user_id = :user_id');
            $panierQuery->execute(['user_id' => $userId]);
            $panierId = $panierQuery->fetchColumn();
            if ($panierId === false) {
                throw new DomainException('Votre panier est vide.');
            }

            $addressQuery = $this->db->prepare(
                'SELECT id FROM adresse WHERE user_id = :user_id ORDER BY id LIMIT 1'
            );
            $addressQuery->execute(['user_id' => $userId]);
            $addressId = $addressQuery->fetchColumn();
            if ($addressId === false) {
                throw new DomainException('Ajoutez une adresse de livraison avant de commander.');
            }

            $itemsQuery = $this->db->prepare(
                'SELECT detail_panier.id AS detail_id, detail_panier.produit_id,
                    detail_panier.quantite, produit.prix, produit.stock, produit.actif,
                    produit.deleted_at
                 FROM detail_panier
                 INNER JOIN produit ON produit.id = detail_panier.produit_id
                 WHERE detail_panier.panier_id = :panier_id
                 ORDER BY detail_panier.id'
            );
            $itemsQuery->execute(['panier_id' => (int) $panierId]);
            $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
            if ($items === []) {
                throw new DomainException('Votre panier est vide.');
            }

            $total = self::SHIPPING_COST;
            foreach ($items as $item) {
                if (
                    (int) $item['actif'] !== 1
                    || $item['deleted_at'] !== null
                    || (int) $item['quantite'] < 1
                    || (int) $item['quantite'] > (int) $item['stock']
                ) {
                    throw new DomainException(
                        'Un article du panier n’est plus disponible dans la quantité demandée.'
                    );
                }
                $total += (float) $item['prix'] * (int) $item['quantite'];
            }

            $insertOrder = $this->db->prepare(
                'INSERT INTO commande (user_id, adresse_id, total, statut)
                 VALUES (:user_id, :adresse_id, :total, :statut)'
            );
            $insertOrder->execute([
                'user_id' => $userId,
                'adresse_id' => (int) $addressId,
                'total' => $total,
                'statut' => self::STATUS_PENDING,
            ]);
            $commandeId = (int) $this->db->lastInsertId();
            (new OrderStatusHistoryModel($this->db))->record(
                $commandeId,
                null,
                self::STATUS_PENDING,
                $userId
            );

            $insertDetail = new DetailCommandeModel($this->db);
            $updateStock = $this->db->prepare('UPDATE produit SET stock = stock - :quantity WHERE id = :id');
            $deletePanierItem = $this->db->prepare('DELETE FROM detail_panier WHERE id = :id');
            foreach ($items as $item) {
                $quantity = (int) $item['quantite'];
                $insertDetail->create($commandeId, (int) $item['produit_id'], $quantity, (float) $item['prix']);
                $updateStock->execute(['quantity' => $quantity, 'id' => (int) $item['produit_id']]);
                $deletePanierItem->execute(['id' => (int) $item['detail_id']]);
            }

            $this->db->commit();
            return $commandeId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{id:int,reference:string,status:string,total:float,date:string,customer:string,city:string,manager:string}|null
     */
    public function findByIdForAdmin(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT commande.id, commande.statut, commande.total, commande.date_commande,
                client.prenom AS client_first_name, client.nom AS client_last_name,
                manager.prenom AS manager_first_name, manager.nom AS manager_last_name,
                adresse.ville
             FROM commande
             LEFT JOIN users AS client ON client.id = commande.user_id
             LEFT JOIN users AS manager ON manager.id = commande.gestionnaire_id
             LEFT JOIN adresse ON adresse.id = commande.adresse_id
             WHERE commande.id = :id'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $id = (int) $row['id'];
        return [
            'id' => $id,
            'reference' => '#CMD-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
            'status' => (string) $row['statut'],
            'total' => (float) $row['total'],
            'date' => (string) $row['date_commande'],
            'customer' => trim(
                (string) ($row['client_first_name'] ?? '') . ' ' . (string) ($row['client_last_name'] ?? '')
            ),
            'city' => (string) ($row['ville'] ?? ''),
            'manager' => trim(
                (string) ($row['manager_first_name'] ?? '') . ' ' . (string) ($row['manager_last_name'] ?? '')
            ),
        ];
    }

    public function validateForManager(int $orderId, int $managerId): bool
    {
        return $this->transitionStatus(
            $orderId,
            self::STATUS_PENDING,
            self::STATUS_VALIDATED,
            $managerId,
            'Cette commande ne peut plus être validée.'
        );
    }

    public function shipForManager(int $orderId, int $managerId): bool
    {
        return $this->transitionStatus(
            $orderId,
            self::STATUS_VALIDATED,
            self::STATUS_SHIPPED,
            $managerId,
            'Seules les commandes validées peuvent être expédiées.'
        );
    }

    private function transitionStatus(
        int $orderId,
        string $expectedStatus,
        string $newStatus,
        int $actorUserId,
        string $invalidTransitionMessage
    ): bool {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT statut FROM commande WHERE id = :id');
            $query->execute(['id' => $orderId]);
            $status = $query->fetchColumn();
            if ($status === false) {
                $this->db->commit();
                return false;
            }

            $oldStatus = (string) $status;
            if (
                $oldStatus !== $expectedStatus
                || !in_array($newStatus, self::ALLOWED_TRANSITIONS[$oldStatus] ?? [], true)
            ) {
                throw new DomainException($invalidTransitionMessage);
            }

            if ($newStatus === self::STATUS_VALIDATED) {
                $update = $this->db->prepare(
                    'UPDATE commande
                     SET statut = :statut, gestionnaire_id = :gestionnaire_id, date_validation = :date_validation
                     WHERE id = :id AND statut = :ancien_statut'
                );
                $update->execute([
                    'statut' => $newStatus,
                    'gestionnaire_id' => $actorUserId,
                    'date_validation' => date('Y-m-d H:i:s'),
                    'id' => $orderId,
                    'ancien_statut' => $oldStatus,
                ]);
            } else {
                $update = $this->db->prepare(
                    'UPDATE commande
                     SET statut = :statut WHERE id = :id AND statut = :ancien_statut'
                );
                $update->execute([
                    'statut' => $newStatus,
                    'id' => $orderId,
                    'ancien_statut' => $oldStatus,
                ]);
            }
            if ($update->rowCount() !== 1) {
                throw new DomainException($invalidTransitionMessage);
            }

            (new OrderStatusHistoryModel($this->db))->record(
                $orderId,
                $oldStatus,
                $newStatus,
                $actorUserId
            );
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
