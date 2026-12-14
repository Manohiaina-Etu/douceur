<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Order;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;

class OrderController
{
    /** @var Engine */ private $app;
    /** @var Order */ private $orders;
    /** @var CsrfToken */ private $csrf;

    public function __construct(Engine $app, SimplePdo $db, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->orders = new Order($db);
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $user = $this->currentUser();
        $manager = $this->isManager($user);
        $query = $this->app->request()->query->getData();
        $overdueOnly = isset($query['overdue']) && $query['overdue'] === '1';
        $messages = ['created' => 'La commande a été créée.', 'updated' => 'La commande a été mise à jour.', 'status' => 'Le statut a été modifié.'];
        $key = $query['success'] ?? '';
        $this->app->render('orders/index', [
            'orders' => $this->orders->allForUser(
                (int) $user['id'],
                $manager,
                $overdueOnly ? (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s') : null
            ),
            'role' => $user['role'],
            'overdueOnly' => $overdueOnly,
            'success' => is_string($key) ? ($messages[$key] ?? null) : null,
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Nouvelle commande', '/orders', ['customer_id' => '', 'order_type' => 'boutique', 'pickup_date' => '', 'notes' => '', 'lines' => [['product_id' => '', 'quantity' => '1']]], [], null);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->validCsrf($data)) {
            $this->app->halt(403, 'Requête refusée ou session expirée.', false);
            return;
        }
        $values = $this->values($data);
        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Nouvelle commande', '/orders', $values, $errors, null);
            return;
        }
        $user = $this->currentUser();
        $id = $this->orders->create((int) $values['customer_id'], (int) $user['id'], $values['order_type'], $this->sqlDate($values['pickup_date']), $values['notes'] !== '' ? $values['notes'] : null, $this->modelLines($values['lines']));
        $this->app->redirect('/orders/' . $id . '?success=created');
    }

    /** @param string|int $id */
    public function show($id): void
    {
        $user = $this->currentUser();
        $order = $this->orders->findForUser((int) $id, (int) $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->renderNotFound();
            return;
        }
        $query = $this->app->request()->query->getData();
        $messages = [
            'created' => 'La commande a été créée.',
            'updated' => 'La commande a été mise à jour.',
            'status' => 'Le statut de la commande a été modifié.',
        ];
        $successKey = $this->stringField($query, 'success');
        $this->app->render('orders/show', [
            'order' => $order,
            'role' => $user['role'],
            'csrfToken' => $this->csrf->get(),
            'canEdit' => $order['status'] === 'draft',
            'success' => $messages[$successKey] ?? null,
        ]);
    }

    /** @param string|int $id */
    public function editForm($id): void
    {
        $user = $this->currentUser();
        $order = $this->orders->findForUser((int) $id, (int) $user['id'], $this->isManager($user));
        if ($order === null) {
            $this->renderNotFound();
            return;
        }
        if ($order['status'] !== 'draft') {
            $this->app->halt(409, 'Seules les commandes en brouillon peuvent être modifiées.', false);
            return;
        }
        $lines = [];
        foreach ($order['lines'] as $line) {
            $lines[] = ['product_id' => (string) $line['product_id'], 'quantity' => (string) $line['quantity']];
        }
        $this->renderForm('Modifier la commande #' . (int) $id, '/orders/' . (int) $id . '/update', [
            'customer_id' => (string) $order['customer_id'], 'order_type' => (string) $order['order_type'],
            'pickup_date' => str_replace(' ', 'T', substr((string) $order['pickup_date'], 0, 16)), 'notes' => (string) ($order['notes'] ?? ''), 'lines' => $lines,
        ], [], null);
    }

    /** @param string|int $id */
    public function update($id): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->validCsrf($data)) {
            $this->app->halt(403, 'Requête refusée ou session expirée.', false);
            return;
        }
        $values = $this->values($data);
        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Modifier la commande #' . (int) $id, '/orders/' . (int) $id . '/update', $values, $errors, null);
            return;
        }
        $user = $this->currentUser();
        $updated = $this->orders->updateDraft((int) $id, (int) $user['id'], $this->isManager($user), (int) $values['customer_id'], $values['order_type'], $this->sqlDate($values['pickup_date']), $values['notes'] !== '' ? $values['notes'] : null, $this->modelLines($values['lines']));
        if (!$updated) {
            $this->renderNotFound();
            return;
        }
        $this->app->redirect('/orders/' . (int) $id . '?success=updated');
    }

    /** @param string|int $id */
    public function status($id): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->validCsrf($data)) {
            $this->app->halt(403, 'Requête refusée ou session expirée.', false);
            return;
        }
        $status = $this->stringField($data, 'status');
        $user = $this->currentUser();
        if (!$this->orders->changeStatus((int) $id, (int) $user['id'], $this->isManager($user), $status)) {
            $this->app->halt(403, 'Cette transition de statut n’est pas autorisée.', false);
            return;
        }
        $this->app->redirect('/orders/' . (int) $id . '?success=status');
    }

    /**
     * @param array<string,mixed> $values
     * @param array<string,string> $errors
     */
    private function renderForm(string $title, string $action, array $values, array $errors, ?string $formError): void
    {
        $this->app->render('orders/form', ['title' => $title, 'action' => $action, 'values' => $values, 'errors' => $errors, 'formError' => $formError, 'customers' => $this->orders->customers(), 'products' => $this->orders->products(), 'csrfToken' => $this->csrf->get()]);
    }

    /** @param array<string,mixed> $data
     *  @return array{customer_id:string,order_type:string,pickup_date:string,notes:string,lines:array<int,array{product_id:string,quantity:string}>}
     */
    private function values(array $data): array
    {
        $ids = isset($data['product_id']) && is_array($data['product_id']) ? $data['product_id'] : [];
        $quantities = isset($data['quantity']) && is_array($data['quantity']) ? $data['quantity'] : [];
        $lines = [];
        foreach ($ids as $index => $id) {
            $lines[] = ['product_id' => is_scalar($id) ? trim((string) $id) : '', 'quantity' => isset($quantities[$index]) && is_scalar($quantities[$index]) ? trim((string) $quantities[$index]) : ''];
        }
        return ['customer_id' => $this->stringField($data, 'customer_id'), 'order_type' => $this->stringField($data, 'order_type'), 'pickup_date' => $this->stringField($data, 'pickup_date'), 'notes' => $this->stringField($data, 'notes'), 'lines' => $lines];
    }

    /** @param array{customer_id:string,order_type:string,pickup_date:string,notes:string,lines:array<int,array{product_id:string,quantity:string}>} $values
     *  @return array<string,string>
     */
    private function validate(array $values): array
    {
        $errors = [];
        $customerId = filter_var($values['customer_id'], FILTER_VALIDATE_INT);
        $customerIds = array_map('intval', array_column($this->orders->customers(), 'id'));
        if (!is_int($customerId) || !in_array($customerId, $customerIds, true)) $errors['customer_id'] = 'Sélectionnez un client valide.';
        if (!in_array($values['order_type'], ['boutique', 'commande_speciale'], true)) $errors['order_type'] = 'Type de commande invalide.';
        $date = \DateTime::createFromFormat('Y-m-d\TH:i', $values['pickup_date']);
        if (!$date || $date->format('Y-m-d\TH:i') !== $values['pickup_date']) $errors['pickup_date'] = 'Indiquez une date et une heure de retrait valides.';
        if (count($values['lines']) < 1 || count($values['lines']) > 30) {
            $errors['lines'] = 'Ajoutez entre 1 et 30 lignes de produits.';
        }
        $productIds = array_map('intval', array_column($this->orders->products(), 'id'));
        foreach ($values['lines'] as $index => $line) {
            if (filter_var($line['product_id'], FILTER_VALIDATE_INT) === false
                || !in_array((int) $line['product_id'], $productIds, true)
            ) {
                $errors['product_id_' . $index] = 'Sélectionnez un produit valide.';
            }
            $quantity = filter_var($line['quantity'], FILTER_VALIDATE_INT);
            if (!is_int($quantity) || $quantity < 1 || $quantity > 10000) {
                $errors['quantity_' . $index] = 'Saisissez une quantité entière de 1 à 10 000.';
            }
        }
        return $errors;
    }

    /** @param array<int,array{product_id:string,quantity:string}> $lines
     *  @return array<int,array{product_id:int,quantity:int}>
     */
    private function modelLines(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $result[] = ['product_id' => (int) $line['product_id'], 'quantity' => (int) $line['quantity']];
        }
        return $result;
    }

    private function sqlDate(string $value): string
    {
        $date = \DateTime::createFromFormat('Y-m-d\TH:i', $value);
        return $date ? $date->format('Y-m-d H:i:s') : $value;
    }

    /** @param array<string,mixed> $data */
    private function validCsrf(array $data): bool { return $this->csrf->isValid($this->stringField($data, 'csrf_token')); }
    /** @param array<string,mixed> $data */
    private function stringField(array $data, string $key): string { $value = $data[$key] ?? ''; return is_string($value) || is_numeric($value) ? trim((string) $value) : ''; }
    /** @return array{id:int,full_name:string,email:string,role:string} */
    private function currentUser(): array
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user)) {
            return ['id' => 0, 'full_name' => '', 'email' => '', 'role' => 'user'];
        }
        return [
            'id' => (int) ($user['id'] ?? 0),
            'full_name' => (string) ($user['full_name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'role' => (string) ($user['role'] ?? 'user'),
        ];
    }
    /** @param array<string,mixed> $user */
    private function isManager(array $user): bool { return in_array($user['role'] ?? '', ['manager', 'admin'], true); }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/404');
    }
}
