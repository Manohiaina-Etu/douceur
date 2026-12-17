<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Customer;
use App\Model\AuditLog;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use LogicException;

class CustomerController
{
    private const PAGE_SIZE = 10;

    /** @var Engine */
    private $app;

    /** @var Customer */
    private $customers;

    /** @var SimplePdo */
    private $db;

    /** @var AuditLog */
    private $auditLog;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, SimplePdo $db, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->db = $db;
        $this->customers = new Customer($db);
        $this->auditLog = new AuditLog($db);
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
        $query = $this->app->request()->query->getData();
        $returnPage = $this->queryPage($query);
        $this->renderForm('Créer un client', '/customers', $this->emptyValues(), [], null, $returnPage);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        $returnPage = $this->postedPage($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Créer un client',
                '/customers',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.',
                $returnPage
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Créer un client', '/customers', $values, $errors, null, $returnPage);
            return;
        }

        $this->customers->createCustomer($this->modelValues($values));
        $this->app->redirect('/customers?page=' . $returnPage . '&success=created');
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $customer = $this->customers->findActiveById((int) $id);
        if ($customer === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $this->app->render('customers/show', [
            'customer' => $customer,
            'returnPage' => $this->queryPage($query),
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
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $returnPage = $this->queryPage($query);
        $this->renderForm(
            'Modifier un client',
            '/customers/' . (int) $id . '/update',
            $this->formValues($customer),
            [],
            null,
            $returnPage
        );
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        $returnPage = $this->postedPage($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Modifier un client',
                '/customers/' . (int) $id . '/update',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.',
                $returnPage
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
                null,
                $returnPage
            );
            return;
        }

        if ($this->customers->updateActiveById((int) $id, $this->modelValues($values)) === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/customers?page=' . $returnPage . '&success=updated');
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $customer = $this->customers->findActiveById((int) $id);
        if ($customer === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $this->app->render('customers/delete', [
            'customer' => $customer,
            'csrfToken' => $this->csrf->get(),
            'returnPage' => $this->queryPage($query),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $data = $this->app->request()->data->getData();
        $returnPage = $this->postedPage($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $customerId = (int) $id;
        $this->db->beginTransaction();
        try {
            $deleted = $this->customers->softDeleteActiveById($customerId);
            if ($deleted) {
                $this->auditLog->recordDeletion($this->currentUserId(), 'customer', $customerId, false);
            }
            if ($deleted) {
                $this->db->commit();
            } else {
                $this->db->rollBack();
            }
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        if (!$deleted) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/customers?page=' . $returnPage . '&success=deleted');
    }

    /**
     * @param string|int $id
     */
    public function restore($id): void
    {
        $data = $this->app->request()->data->getData();
        $returnPage = $this->postedPage($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        if (!$this->customers->restoreDeletedById((int) $id)) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/customers/trash?page=' . $returnPage . '&success=restored');
    }

    /**
     * @param string|int $id
     */
    public function confirmPurge($id): void
    {
        $customer = $this->customers->findDeletedById((int) $id);
        if ($customer === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $this->app->render('customers/purge', [
            'customer' => $customer,
            'csrfToken' => $this->csrf->get(),
            'error' => null,
            'returnPage' => $this->queryPage($query),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function permanentlyDelete($id): void
    {
        $customerId = (int) $id;
        $data = $this->app->request()->data->getData();
        $returnPage = $this->postedPage($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $this->db->beginTransaction();
        try {
            $result = $this->customers->permanentlyDeleteDeletedById($customerId);
            if ($result === 'deleted') {
                $this->auditLog->recordDeletion($this->currentUserId(), 'customer', $customerId, true);
                $this->db->commit();
            } else {
                $this->db->rollBack();
            }
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        if ($result === 'not_found') {
            $this->renderNotFound();
            return;
        }
        if ($result === 'in_use') {
            $customer = $this->customers->findDeletedById($customerId);
            if ($customer === null) {
                $this->renderNotFound();
                return;
            }
            $this->app->response()->status(422);
            $this->app->render('customers/purge', [
                'customer' => $customer,
                'csrfToken' => $this->csrf->get(),
                'error' => 'Ce client est associé à une ou plusieurs commandes et ne peut pas être supprimé définitivement.',
                'returnPage' => $returnPage,
            ]);
            return;
        }

        $this->app->redirect('/customers/trash?page=' . $returnPage . '&success=purged');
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
        ?string $formError,
        int $returnPage
    ): void {
        $this->app->render('customers/form', [
            'title' => $title,
            'action' => $action,
            'values' => $values,
            'errors' => $errors,
            'formError' => $formError,
            'csrfToken' => $this->csrf->get(),
            'returnPage' => $returnPage,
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
        return $this->queryPage($query);
    }

    /**
     * @param array<string,mixed> $query
     */
    private function queryPage(array $query): int
    {
        $requestedPage = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT);

        return is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function postedPage(array $data): int
    {
        $requestedPage = filter_var($data['return_page'] ?? 1, FILTER_VALIDATE_INT);

        return is_int($requestedPage) && $requestedPage > 0 ? $requestedPage : 1;
    }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/404');
    }

    private function currentUserId(): int
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user) || !isset($user['id']) || !is_numeric($user['id'])) {
            throw new LogicException('Authenticated user context is missing.');
        }
        return (int) $user['id'];
    }
}
