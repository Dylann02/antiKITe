<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int         $id
 * @property string      $libelle
 * @property string|null $description
 * @property User[]      $users
 */
class Role extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'users' => [self::HAS_MANY, User::class, 'role_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'role');
    }
}
