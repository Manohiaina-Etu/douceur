<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;

abstract class RoleAuthorizationMiddleware
{
    /** @var Engine */
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    /**
     * @return array<int,string>
     */
    abstract protected function allowedRoles(): array;

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user) || !isset($user['role']) || !is_string($user['role'])) {
            return false;
        }

        return in_array($user['role'], $this->allowedRoles(), true);
    }
}
