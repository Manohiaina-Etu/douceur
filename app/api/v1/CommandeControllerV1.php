<?php

declare(strict_types=1);

namespace App\api\v1;

use App\Model\Order;
use flight\database\SimplePdo;
use flight\Engine;

class CommandeControllerV1
{
    /** @var Engine */
    private $app;

    /** @var Order */
    private $orders;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->orders = new Order($db);
    }

    public function lister(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->app->json(['error' => 'Authentication required'], 401);
            return;
        }

        $this->app->json(
            $this->orders->allForUser($user['id'], $this->isManager($user)),
            200,
            true,
            'utf-8',
            JSON_PRETTY_PRINT
        );
    }

    /** @param string|int $id */
    public function lire($id): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->app->json(['error' => 'Authentication required'], 401);
            return;
        }

        $order = $this->orders->findForUser((int) $id, $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->app->json(['error' => 'Order not found'], 404);
            return;
        }

        $this->app->json($order, 200, true, 'utf-8', JSON_PRETTY_PRINT);
    }

    /**
     * @return array{id:int,role:string}|null
     */
    private function currentUser(): ?array
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user) || !isset($user['id'], $user['role'])) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'role' => (string) $user['role'],
        ];
    }

    /**
     * @param array{id:int,role:string} $user
     */
    private function isManager(array $user): bool
    {
        return in_array($user['role'], ['manager', 'admin'], true);
    }
}
