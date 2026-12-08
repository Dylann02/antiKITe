<?php

declare(strict_types=1);

namespace App\Middleware;

class BasketAccessMiddleware extends AuthMiddleware
{
    /**
     * @return list<string>
     */
    protected function allowedRoles(): array
    {
        return ['utilisateur'];
    }
}
