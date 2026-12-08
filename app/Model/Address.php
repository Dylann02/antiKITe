<?php

declare(strict_types=1);

namespace App\Model;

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
}
