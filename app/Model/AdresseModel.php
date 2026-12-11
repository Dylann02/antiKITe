<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;

class AdresseModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAllByUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM adresse WHERE user_id = :user_id ORDER BY id');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT * FROM adresse WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function createForUser(
        int $userId,
        string $street,
        string $city,
        string $postalCode,
        string $country
    ): void {
        $existingAddress = $this->db->prepare('SELECT id FROM adresse WHERE user_id = :user_id LIMIT 1');
        $existingAddress->execute(['user_id' => $userId]);
        if ($existingAddress->fetchColumn() !== false) {
            throw new DomainException('Une adresse de livraison est déjà enregistrée.');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO adresse (user_id, rue, ville, code_postal, pays)
             VALUES (:user_id, :rue, :ville, :code_postal, :pays)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'rue' => $street,
            'ville' => $city,
            'code_postal' => $postalCode,
            'pays' => $country,
        ]);
    }
}
