<?php

declare(strict_types=1);

namespace App\Middleware;

class AdminRoleMiddleware extends RoleAuthorizationMiddleware
{
    /**
     * @return array<int,string>
     */
    protected function allowedRoles(): array
    {
        return ['admin'];
    }
}
