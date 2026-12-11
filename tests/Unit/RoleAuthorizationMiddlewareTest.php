<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AdminRoleMiddleware;
use App\Middleware\ManagerRoleMiddleware;
use flight\Engine;
use PHPUnit\Framework\TestCase;

class RoleAuthorizationMiddlewareTest extends TestCase
{
    public function testManagerRoleAllowsManagersAndAdministratorsOnly(): void
    {
        self::assertTrue($this->managerMiddleware('manager')->before([]));
        self::assertTrue($this->managerMiddleware('admin')->before([]));
        self::assertFalse($this->managerMiddleware('user')->before([]));
    }

    public function testAdministratorRoleAllowsAdministratorsOnly(): void
    {
        self::assertTrue($this->adminMiddleware('admin')->before([]));
        self::assertFalse($this->adminMiddleware('manager')->before([]));
        self::assertFalse($this->adminMiddleware('user')->before([]));
    }

    private function managerMiddleware(string $role): ManagerRoleMiddleware
    {
        $app = $this->mockAppForRole($role);
        return new ManagerRoleMiddleware($app);
    }

    private function adminMiddleware(string $role): AdminRoleMiddleware
    {
        $app = $this->mockAppForRole($role);
        return new AdminRoleMiddleware($app);
    }

    private function mockAppForRole(string $role): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $app->method('get')->with('auth.user')->willReturn(['role' => $role]);

        return $app;
    }
}
