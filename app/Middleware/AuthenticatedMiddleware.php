<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\AuthService;
use flight\Engine;

class AuthenticatedMiddleware
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    public function __construct(Engine $app, AuthService $auth)
    {
        $this->app = $app;
        $this->auth = $auth;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return false;
        }

        $this->app->set('auth.user', $user);
        return true;
    }
}
