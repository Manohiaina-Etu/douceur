<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Customer;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;

class CustomerController
{
    private const PAGE_SIZE = 10;

    /** @var Engine */
    private $app;

    /** @var Customer */
    private $customers;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, SimplePdo $db, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->customers = new Customer($db);
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $query = $this->app->request()->query->getData();
        $requestedPage = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);
        $page = is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
        $total = $this->customers->countActive();
        $totalPages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $totalPages);

        $messages = [
            'created' => 'Le client a été créé.',
            'updated' => 'Le client a été modifié.',
            'deleted' => 'Le client a été supprimé.',
        ];
        $successKey = $query['success'] ?? '';
        $success = is_string($successKey) ? ($messages[$successKey] ?? null) : null;

        $this->app->render('customers/index', [
            'customers' => $this->customers->findActivePage($page, self::PAGE_SIZE),
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'success' => $success,
            'role' => $this->currentRole(),
        ]);
    }

    public function trash(): void
    {
        $page = $this->requestedPage();
        $total = $this->customers->countDeleted();
        $totalPages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $totalPages);
        $query = $this->app->request()->query->getData();
        $successKey = $query['success'] ?? '';
        $messages = [
            'restored' => 'Le client a été restauré.',
            'purged' => 'Le client a été définitivement supprimé.',
        ];

        $this->app->render('customers/trash', [
            'customers' => $this->customers->findDeletedPage($page, self::PAGE_SIZE),
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
            'csrfToken' => $this->csrf->get(),
            'role' => $this->currentRole(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Créer un client', '/customers', $this->emptyValues(), [], null);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Créer un client',
                '/customers',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.'
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Créer un client', '/customers', $values, $errors, null);
            return;
        }

        $this->customers->createCustomer($this->modelValues($values));
        $this->app->redirect('/customers?success=created');
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $customer = $this->customers->findActiveById((int) $id);
        if ($customer === null) {
            $this->app->halt(404, 'Client introuvable.', false);
            return;
        }

        $this->app->render('customers/show', [
            'customer' => $customer,
            'role' => $this->currentRole(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        $customer = $this->customers->findActiveById((int) $id);
        if ($customer === null) {
            $this->app->halt(404, 'Client introuvable.', false);
            return;
        }

        $this->renderForm(
            'Modifier un client',
            '/customers/' . (int) $id . '/update',
            $this->formValues($customer),
            [],
            null
        );
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Modifier un client',
                '/customers/' . (int) $id . '/update',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.'
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm(
                'Modifier un client',
                '/customers/' . (int) $id . '/update',
                $values,
                $errors,
                null
            );
            return;
        }

        if ($this->customers->updateActiveById((int) $id, $this->modelValues($values)) === null) {
            $this->app->halt(404, 'Client introuvable.', false);
            return;
        }

        $this->app->redirect('/customers?success=updated');
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $customer = $this->customers->findActiveById((int) $id);
        if ($customer === null) {
            $this->app->halt(404, 'Client introuvable.', false);
            return;
        }

        $this->app->render('customers/delete', [
            'customer' => $customer,
            'csrfToken' => $this->csrf->get(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        if (!$this->customers->softDeleteActiveById((int) $id)) {
            $this->app->halt(404, 'Client introuvable.', false);
            return;
        }

        $this->app->redirect('/customers?success=deleted');
    }

    /**
     * @param string|int $id
     */
    public function restore($id): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        if (!$this->customers->restoreDeletedById((int) $id)) {
            $this->app->halt(404, 'Client supprimé introuvable.', false);
            return;
        }

        $this->app->redirect('/customers/trash?success=restored');
    }

    /**
     * @param string|int $id
     */
    public function confirmPurge($id): void
    {
        $customer = $this->customers->findDeletedById((int) $id);
        if ($customer === null) {
            $this->app->halt(404, 'Client supprimé introuvable.', false);
            return;
        }

        $this->app->render('customers/purge', [
            'customer' => $customer,
            'csrfToken' => $this->csrf->get(),
            'error' => null,
        ]);
    }

    /**
     * @param string|int $id
     */
    public function permanentlyDelete($id): void
    {
        $customerId = (int) $id;
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $result = $this->customers->permanentlyDeleteDeletedById($customerId);
        if ($result === 'not_found') {
            $this->app->halt(404, 'Client supprimé introuvable.', false);
            return;
        }
        if ($result === 'in_use') {
            $customer = $this->customers->findDeletedById($customerId);
            if ($customer === null) {
                $this->app->halt(404, 'Client supprimé introuvable.', false);
                return;
            }
            $this->app->response()->status(422);
            $this->app->render('customers/purge', [
                'customer' => $customer,
                'csrfToken' => $this->csrf->get(),
                'error' => 'Ce client est associé à une ou plusieurs commandes et ne peut pas être supprimé définitivement.',
            ]);
            return;
        }

        $this->app->redirect('/customers/trash?success=purged');
    }

    /**
     * @param array<string,mixed> $values
     * @param array<string,string> $errors
     */
    private function renderForm(
        string $title,
        string $action,
        array $values,
        array $errors,
        ?string $formError
    ): void {
        $this->app->render('customers/form', [
            'title' => $title,
            'action' => $action,
            'values' => $values,
            'errors' => $errors,
            'formError' => $formError,
            'csrfToken' => $this->csrf->get(),
        ]);
    }

    /**
     * @return array{full_name:string,phone:string,email:string,notes:string}
     */
    private function emptyValues(): array
    {
        return [
            'full_name' => '',
            'phone' => '',
            'email' => '',
            'notes' => '',
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{full_name:string,phone:string,email:string,notes:string}
     */
    private function formValues(array $data): array
    {
        return [
            'full_name' => $this->stringField($data, 'full_name'),
            'phone' => $this->stringField($data, 'phone'),
            'email' => $this->stringField($data, 'email'),
            'notes' => $this->stringField($data, 'notes'),
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    private function stringField(array $data, string $key): string
    {
        $value = $data[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param array{full_name:string,phone:string,email:string,notes:string} $values
     * @return array<string,string>
     */
    private function validate(array $values): array
    {
        $errors = [];
        if (strlen($values['full_name']) < 2 || strlen($values['full_name']) > 120) {
            $errors['full_name'] = 'Saisissez un nom de 2 à 120 caractères.';
        }

        if (strlen($values['phone']) > 50
            || ($values['phone'] !== ''
                && preg_match('/^[0-9+().\s-]+$/', $values['phone']) !== 1)
        ) {
            $errors['phone'] = 'Saisissez un numéro de téléphone valide (50 caractères maximum).';
        }

        if (strlen($values['email']) > 254
            || ($values['email'] !== ''
                && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false)
        ) {
            $errors['email'] = 'Saisissez une adresse e-mail valide (254 caractères maximum).';
        }

        if (strlen($values['notes']) > 2000) {
            $errors['notes'] = 'Les notes ne peuvent pas dépasser 2 000 caractères.';
        }

        return $errors;
    }

    /**
     * @param array{full_name:string,phone:string,email:string,notes:string} $values
     * @return array{full_name:string,phone:string|null,email:string|null,notes:string|null}
     */
    private function modelValues(array $values): array
    {
        return [
            'full_name' => $values['full_name'],
            'phone' => $values['phone'] === '' ? null : $values['phone'],
            'email' => $values['email'] === '' ? null : $values['email'],
            'notes' => $values['notes'] === '' ? null : $values['notes'],
        ];
    }

    private function currentRole(): string
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user) || !isset($user['role']) || !is_string($user['role'])) {
            return '';
        }

        return $user['role'];
    }

    private function requestedPage(): int
    {
        $query = $this->app->request()->query->getData();
        $requestedPage = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);

        return is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
    }
}
