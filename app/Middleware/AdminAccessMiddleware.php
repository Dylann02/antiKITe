<?php

declare(strict_types=1);

namespace App\Middleware;

class AdminAccessMiddleware extends AuthMiddleware
{
    /**
     * @return list<string>
     */
    protected function allowedRoles(): array
    {
        return ['admin'];
    }
}
