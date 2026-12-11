<?php

declare(strict_types=1);

namespace App\Middleware;

class ManagerRoleMiddleware extends RoleAuthorizationMiddleware
{
    /**
     * @return array<int,string>
     */
    protected function allowedRoles(): array
    {
        return ['manager', 'admin'];
    }
}
