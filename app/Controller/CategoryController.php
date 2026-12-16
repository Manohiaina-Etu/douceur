<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\AuditLog;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use LogicException;

class CategoryController
{
    /** @var Engine */
    private $app;

    /** @var Category */
    private $categories;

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
        $this->categories = new Category($db);
        $this->auditLog = new AuditLog($db);
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $query = $this->app->request()->query->getData();
        $messages = [
            'created' => 'La catégorie a été créée.',
            'updated' => 'La catégorie a été modifiée.',
            'deleted' => 'La catégorie a été archivée.',
        ];
        $successKey = $query['success'] ?? '';

        $this->app->render('categories/index', [
            'categories' => $this->categories->allWithProductCounts(),
            'role' => $this->currentRole(),
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
        ]);
    }

    public function trash(): void
    {
        $query = $this->app->request()->query->getData();
        $successKey = $query['success'] ?? '';
        $messages = [
            'restored' => 'La catégorie a été restaurée.',
            'purged' => 'La catégorie a été définitivement supprimée.',
        ];

        $this->app->render('categories/trash', [
            'categories' => $this->categories->deletedWithProductCounts(),
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
            'csrfToken' => $this->csrf->get(),
            'role' => $this->currentRole(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Créer une catégorie', '/categories', [
            'name' => '',
            'description' => '',
        ], [], null);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Créer une catégorie',
                '/categories',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.'
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Créer une catégorie', '/categories', $values, $errors, null);
            return;
        }

        if ($this->categories->nameExists($values['name'])) {
            $this->app->response()->status(422);
            $this->renderForm(
                'Créer une catégorie',
                '/categories',
                $values,
                ['name' => 'Une catégorie porte déjà ce nom.'],
                null
            );
            return;
        }

        $this->categories->createCategory($this->modelValues($values));
        $this->app->redirect('/categories?success=created');
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        $category = $this->categories->findById((int) $id);
        if ($category === null) {
            $this->renderNotFound();
            return;
        }

        $this->renderForm(
            'Modifier une catégorie',
            '/categories/' . (int) $id . '/update',
            $this->formValues($category),
            [],
            null
        );
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $categoryId = (int) $id;
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Modifier une catégorie',
                '/categories/' . $categoryId . '/update',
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
                'Modifier une catégorie',
                '/categories/' . $categoryId . '/update',
                $values,
                $errors,
                null
            );
            return;
        }

        if ($this->categories->nameExists($values['name'], $categoryId)) {
            $this->app->response()->status(422);
            $this->renderForm(
                'Modifier une catégorie',
                '/categories/' . $categoryId . '/update',
                $values,
                ['name' => 'Une catégorie porte déjà ce nom.'],
                null
            );
            return;
        }

        if ($this->categories->updateById($categoryId, $this->modelValues($values)) === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/categories?success=updated');
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $category = $this->categories->findById((int) $id);
        if ($category === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->render('categories/delete', [
            'category' => $category,
            'hasActiveProducts' => $this->categories->hasActiveProducts((int) $id),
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

        $categoryId = (int) $id;
        $this->db->beginTransaction();
        try {
            $result = $this->categories->softDeleteActiveById($categoryId);
            if ($result === 'deleted') {
                $this->auditLog->recordDeletion($this->currentUserId(), 'category', $categoryId, false);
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
        if ($result === 'has_active_products') {
            $this->app->halt(409, 'Archivez d’abord les produits actifs de cette catégorie.', false);
            return;
        }

        $this->app->redirect('/categories?success=deleted');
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
        if (!$this->categories->restoreDeletedById((int) $id)) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/categories/trash?success=restored');
    }

    /**
     * @param string|int $id
     */
    public function confirmPurge($id): void
    {
        $category = $this->categories->findDeletedById((int) $id);
        if ($category === null) {
            $this->renderNotFound();
            return;
        }

        $this->renderPurge($category, null);
    }

    /**
     * @param string|int $id
     */
    public function permanentlyDelete($id): void
    {
        $categoryId = (int) $id;
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $this->db->beginTransaction();
        try {
            $result = $this->categories->permanentlyDeleteDeletedById($categoryId);
            if ($result === 'deleted') {
                $this->auditLog->recordDeletion($this->currentUserId(), 'category', $categoryId, true);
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
        if ($result === 'has_products') {
            $category = $this->categories->findDeletedById($categoryId);
            if ($category === null) {
                $this->renderNotFound();
                return;
            }
            $this->app->response()->status(422);
            $this->renderPurge(
                $category,
                'Cette catégorie contient encore des produits archivés. Supprimez définitivement ces produits en premier.'
            );
            return;
        }

        $this->app->redirect('/categories/trash?success=purged');
    }

    /**
     * @param array<string,mixed> $category
     */
    private function renderPurge(array $category, ?string $error): void
    {
        $this->app->render('categories/purge', [
            'category' => $category,
            'csrfToken' => $this->csrf->get(),
            'error' => $error,
        ]);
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
        $this->app->render('categories/form', [
            'title' => $title,
            'action' => $action,
            'values' => $values,
            'errors' => $errors,
            'formError' => $formError,
            'csrfToken' => $this->csrf->get(),
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{name:string,description:string}
     */
    private function formValues(array $data): array
    {
        return [
            'name' => $this->stringField($data, 'name'),
            'description' => $this->stringField($data, 'description'),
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
     * @param array{name:string,description:string} $values
     * @return array<string,string>
     */
    private function validate(array $values): array
    {
        $errors = [];
        if (strlen($values['name']) < 2 || strlen($values['name']) > 120) {
            $errors['name'] = 'Saisissez un nom de 2 à 120 caractères.';
        }
        if (strlen($values['description']) > 1000) {
            $errors['description'] = 'La description ne peut pas dépasser 1 000 caractères.';
        }

        return $errors;
    }

    /**
     * @param array{name:string,description:string} $values
     * @return array{name:string,description:string|null}
     */
    private function modelValues(array $values): array
    {
        return [
            'name' => $values['name'],
            'description' => $values['description'] === '' ? null : $values['description'],
        ];
    }

    private function currentRole(): string
    {
        $user = $this->app->get('auth.user');
        return is_array($user) && isset($user['role']) && is_string($user['role'])
            ? $user['role']
            : '';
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
