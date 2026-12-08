<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use flight\ActiveRecord;

/**
 * @property int    $id
 * @property int    $user_id
 * @property string $rue
 * @property string $ville
 * @property string $code_postal
 * @property string $pays
 * @property User   $user
 */
class Address extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'user' => [self::BELONGS_TO, User::class, 'user_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'adresse');
    }

    public function createForUser(int $userId, string $street, string $city, string $postalCode, string $country): void
    {
        $existingAddress = (new self($this->getDatabaseConnection()))
            ->eq('user_id', $userId)
            ->find();
        if ($existingAddress instanceof self && $existingAddress->isHydrated()) {
            throw new DomainException('Une adresse de livraison est déjà enregistrée.');
        }

        $address = new self($this->getDatabaseConnection());
        $address->user_id = $userId;
        $address->rue = $street;
        $address->ville = $city;
        $address->code_postal = $postalCode;
        $address->pays = $country;
        $address->insert();
    }
}
