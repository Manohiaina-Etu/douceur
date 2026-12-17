<?php

declare(strict_types=1);

namespace App\api\v1;

use App\api\Reponse;
use App\Model\Order;
use flight\database\SimplePdo;
use flight\Engine;
use InvalidArgumentException;

class CommandeControllerV1
{
    /** @var Engine */
    private $app;

    /** @var Order */
    private $orders;

    /** @var Reponse */
    private $reponse;

    public function __construct(Engine $app, SimplePdo $db, Reponse $reponse)
    {
        $this->app = $app;
        $this->orders = new Order($db);
        $this->reponse = $reponse;
    }

    public function lister(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->reponse->erreur('Authentification requise', 401);
            return;
        }

        $this->reponse->ok($this->orders->allForUser($user['id'], $this->isManager($user)));
    }

    /** @param string|int $id */
    public function lire($id): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->reponse->erreur('Authentification requise', 401);
            return;
        }

        $order = $this->orders->findForUser((int) $id, $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->reponse->erreur('Commande introuvable', 404);
            return;
        }

        $this->reponse->ok($order);
    }

    public function creer(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->reponse->erreur('Authentification requise', 401);
            return;
        }

        $data = $this->requestData();
        if ($data === null) {
            return;
        }

        try {
            $id = $this->orders->create(
                $data['customer_id'],
                $user['id'],
                $data['order_type'],
                $data['pickup_date'],
                $data['notes'],
                $data['lines']
            );
        } catch (InvalidArgumentException $exception) {
            $this->reponse->erreur('lines : ' . $exception->getMessage(), 400);
            return;
        }

        $this->app->response()->header('Location', '/api/v1/orders/' . $id);
        $this->reponse->ok(['id' => $id], 201);
    }

    /** @param string|int $id */
    public function modifier($id): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->reponse->erreur('Authentification requise', 401);
            return;
        }

        $orderId = (int) $id;
        $order = $this->orders->findForUser($orderId, $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->reponse->erreur('Commande introuvable', 404);
            return;
        }
        if (($order['status'] ?? null) !== 'draft') {
            $this->reponse->erreur('Seules les commandes en brouillon peuvent être modifiées', 409);
            return;
        }

        $data = $this->requestData();
        if ($data === null) {
            return;
        }

        try {
            $updated = $this->orders->updateDraft(
                $orderId,
                $user['id'],
                $this->isManager($user),
                $data['customer_id'],
                $data['order_type'],
                $data['pickup_date'],
                $data['notes'],
                $data['lines']
            );
        } catch (InvalidArgumentException $exception) {
            $this->reponse->erreur('lines : ' . $exception->getMessage(), 400);
            return;
        }

        if (!$updated) {
            $this->reponse->erreur('Commande introuvable ou non modifiable', 404);
            return;
        }

        $updatedOrder = $this->orders->findForUser($orderId, $user['id'], $this->isManager($user));
        if ($updatedOrder === null) {
            $this->reponse->erreur('Commande introuvable', 404);
            return;
        }

        $this->reponse->ok($updatedOrder);
    }

    /** @param string|int $id */
    public function supprimer($id): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->reponse->erreur('Authentification requise', 401);
            return;
        }

        $orderId = (int) $id;
        $manager = $this->isManager($user);
        if ($this->orders->findForUser($orderId, $user['id'], $manager) === null) {
            $this->reponse->erreur('Commande introuvable', 404);
            return;
        }

        if (!$this->orders->changeStatus($orderId, $user['id'], $manager, 'annulee')) {
            $this->reponse->erreur('La commande ne peut pas être annulée dans son état actuel', 409);
            return;
        }

        $this->app->response()->status(204);
    }

    /**
     * @return array{
     *     customer_id:int,
     *     order_type:string,
     *     pickup_date:string,
     *     notes:?string,
     *     lines:array<int,array{product_id:int,quantity:int}>
     * }|null
     */
    private function requestData(): ?array
    {
        $data = json_decode($this->app->request()->getBody(), true);
        if (!is_array($data)) {
            $this->reponse->erreur('Corps JSON invalide', 400);
            return null;
        }

        $errors = $this->orders->valider($data, true);
        if ($errors !== []) {
            $field = array_key_first($errors);
            $this->reponse->erreur($field . ' : ' . $errors[$field], 400);
            return null;
        }

        $customerId = filter_var($data['customer_id'], FILTER_VALIDATE_INT);
        $date = \DateTime::createFromFormat('!Y-m-d\TH:i', (string) $data['pickup_date']);
        if (!is_int($customerId) || $date === false || !is_string($data['order_type'])) {
            throw new \LogicException('Validated order data could not be normalized.');
        }

        $notes = $data['notes'] ?? null;
        if (is_string($notes)) {
            $notes = trim($notes);
            if ($notes === '') {
                $notes = null;
            }
        }

        $normalizedLines = [];
        foreach ($data['lines'] as $line) {
            if (!is_array($line)) {
                throw new \LogicException('Validated order lines could not be normalized.');
            }
            $productId = filter_var($line['product_id'], FILTER_VALIDATE_INT);
            $quantity = filter_var($line['quantity'], FILTER_VALIDATE_INT);
            if (!is_int($productId) || !is_int($quantity)) {
                throw new \LogicException('Validated order line values could not be normalized.');
            }
            $normalizedLines[] = ['product_id' => $productId, 'quantity' => $quantity];
        }

        return [
            'customer_id' => $customerId,
            'order_type' => $data['order_type'],
            'pickup_date' => $date->format('Y-m-d H:i:s'),
            'notes' => $notes,
            'lines' => $normalizedLines,
        ];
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
