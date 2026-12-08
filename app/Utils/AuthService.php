<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\User;
use flight\database\SimplePdo;

final class AuthService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{id:int, name:string, email:string, role:string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        return (new User($this->db))->authenticate($email, $password);
    }
}
