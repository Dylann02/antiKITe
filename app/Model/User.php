<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int         $id
 * @property string      $nom
 * @property string      $prenom
 * @property string      $email
 * @property string      $password_hash
 * @property int         $role_id
 * @property string|null $telephone
 * @property string|null $created_at
 * @property Role        $role
 * @property Address[]   $addresses
 * @property Order[]     $orders
 * @property Order[]     $managedOrders
 */
class User extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'role' => [self::BELONGS_TO, Role::class, 'role_id'],
        'addresses' => [self::HAS_MANY, Address::class, 'user_id'],
        'orders' => [self::HAS_MANY, Order::class, 'user_id'],
        'managedOrders' => [self::HAS_MANY, Order::class, 'gestionnaire_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'users');
    }

    /**
     * @return array{id:int, name:string, email:string, role:string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $user = (new self($this->getDatabaseConnection()))
            ->with('role')
            ->eq('email', strtolower(trim($email)))
            ->find();

        if (!($user instanceof self) || !$user->isHydrated()) {
            return null;
        }

        $data = $user->getData();
        $role = $user->role;
        if (!($role instanceof Role) || !$role->isHydrated()) {
            return null;
        }

        $roleData = $role->getData();
        if (!isset($data['password_hash'], $data['id'], $data['email'], $roleData['libelle'])) {
            return null;
        }

        if (!is_string($data['password_hash']) || !password_verify($password, $data['password_hash'])) {
            return null;
        }

        return [
            'id' => (int) $data['id'],
            'name' => trim((string) ($data['prenom'] ?? '') . ' ' . (string) ($data['nom'] ?? '')),
            'email' => (string) $data['email'],
            'role' => (string) $roleData['libelle'],
        ];
    }
}
