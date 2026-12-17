<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\AuditLog;
use App\Model\Product;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use LogicException;

class ProductController
{
    /** @var Engine */
    private $app;

    /** @var Product */
    private $products;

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
        $this->products = new Product($db);
        $this->categories = new Category($db);
        $this->auditLog = new AuditLog($db);
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $query = $this->app->request()->query->getData();
        $search = $this->queryField($query, 'search');
        $filterErrors = [];
        if (strlen($search) > 120) {
            $search = substr($search, 0, 120);
            $filterErrors[] = 'La recherche est limitée à 120 caractères.';
        }

        $category = $this->queryField($query, 'category');
        $categoryId = null;
        if ($category !== '') {
            $parsedCategoryId = filter_var($category, FILTER_VALIDATE_INT);
            if (!is_int($parsedCategoryId) || $parsedCategoryId < 1
                || !$this->categories->existsById($parsedCategoryId)
            ) {
                $filterErrors[] = 'La catégorie sélectionnée est invalide.';
                $category = '';
            } else {
                $categoryId = $parsedCategoryId;
            }
        }

        $availabilityValue = $this->queryField($query, 'availability');
        $availability = null;
        if ($availabilityValue !== '') {
            if (!in_array($availabilityValue, ['0', '1'], true)) {
                $filterErrors[] = 'Le filtre de disponibilité est invalide.';
                $availabilityValue = '';
            } else {
                $availability = (int) $availabilityValue;
            }
        }

        $stockFilter = $this->queryField($query, 'stock');
        if (!in_array($stockFilter, ['', 'low'], true)) {
            $filterErrors[] = 'Le filtre de stock est invalide.';
            $stockFilter = '';
        }

        $sortableColumns = ['name', 'category', 'unit_price', 'stock_qty', 'is_available'];
        $sort = $this->queryField($query, 'sort');
        if ($sort === '') {
            $sort = 'name';
        } elseif (!in_array($sort, $sortableColumns, true)) {
            $sort = 'name';
            $filterErrors[] = 'La colonne de tri est invalide.';
        }

        $direction = strtolower($this->queryField($query, 'direction'));
        if ($direction === '') {
            $direction = 'asc';
        } elseif (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
            $filterErrors[] = 'Le sens du tri est invalide.';
        }

        $sortQueries = [];
        foreach ($sortableColumns as $column) {
            $nextDirection = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';
            $sortQueries[$column] = http_build_query([
                'search' => $search,
                'category' => $categoryId === null ? $category : (string) $categoryId,
                'availability' => $availability === null ? $availabilityValue : (string) $availability,
                'stock' => $stockFilter,
                'sort' => $column,
                'direction' => $nextDirection,
            ], '', '&', PHP_QUERY_RFC3986);
        }
        $returnContext = $this->returnContext([
            'return_search' => $search,
            'return_category' => $categoryId === null ? $category : (string) $categoryId,
            'return_availability' => $availability === null ? $availabilityValue : (string) $availability,
            'return_sort' => $sort,
            'return_direction' => $direction,
        ]);

        $messages = [
            'created' => 'Le produit a été créé.',
            'updated' => 'Le produit a été modifié.',
            'deleted' => 'Le produit a été archivé.',
        ];
        $successKey = $query['success'] ?? '';

        $this->app->render('products/index', [
            'products' => $this->products->allActiveWithCategories(
                $search === '' ? null : $search,
                $categoryId,
                $availability,
                $sort,
                $direction,
                $stockFilter === 'low'
            ),
            'categories' => $this->categories->all(),
            'search' => $search,
            'categoryId' => $categoryId === null ? $category : (string) $categoryId,
            'availability' => $availability === null ? $availabilityValue : (string) $availability,
            'stockFilter' => $stockFilter,
            'sortQueries' => $sortQueries,
            'sort' => $sort,
            'direction' => $direction,
            'hasFilters' => $search !== '' || $categoryId !== null || $availability !== null || $stockFilter === 'low',
            'filterErrors' => $filterErrors,
            'role' => $this->currentRole(),
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
            'returnContext' => $returnContext,
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    public function trash(): void
    {
        $query = $this->app->request()->query->getData();
        $successKey = $query['success'] ?? '';
        $messages = [
            'restored' => 'Le produit a été restauré.',
            'purged' => 'Le produit a été définitivement supprimé.',
        ];
        $returnContext = $this->returnContext($query);

        $this->app->render('products/trash', [
            'products' => $this->products->findDeletedWithCategories(),
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
            'csrfToken' => $this->csrf->get(),
            'role' => $this->currentRole(),
            'returnContext' => $returnContext,
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    public function createForm(): void
    {
        $query = $this->app->request()->query->getData();
        $returnContext = $this->returnContext($query);
        $this->renderForm('Créer un produit', '/products', $this->emptyValues(), [], null, $returnContext);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        $returnContext = $this->returnContext($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Créer un produit',
                '/products',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.',
                $returnContext
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Créer un produit', '/products', $values, $errors, null, $returnContext);
            return;
        }

        $this->products->createProduct($this->modelValues($values));
        $this->app->redirect($this->productListUrl($returnContext, 'created'));
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $returnContext = $this->returnContext($query);
        $this->app->render('products/show', [
            'product' => $product,
            'role' => $this->currentRole(),
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $returnContext = $this->returnContext($query);
        $this->app->render('products/delete', [
            'product' => $product,
            'csrfToken' => $this->csrf->get(),
            'returnContext' => $returnContext,
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $data = $this->app->request()->data->getData();
        $returnContext = $this->returnContext($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }
        $productId = (int) $id;
        $this->db->beginTransaction();
        try {
            $deleted = $this->products->softDeleteActiveById($productId);
            if ($deleted) {
                $this->auditLog->recordDeletion($this->currentUserId(), 'product', $productId, false);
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

        $this->app->redirect($this->productListUrl($returnContext, 'deleted'));
    }

    /**
     * @param string|int $id
     */
    public function restore($id): void
    {
        $data = $this->app->request()->data->getData();
        $returnContext = $this->returnContext($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $result = $this->products->restoreDeletedById((int) $id);
        if ($result === 'not_found') {
            $this->renderNotFound();
            return;
        }
        if ($result === 'category_deleted') {
            $this->app->halt(409, 'Restaurez d’abord la catégorie liée à ce produit.', false);
            return;
        }

        $this->app->redirect('/products/trash?' . $this->returnQuery($returnContext) . '&success=restored');
    }

    /**
     * @param string|int $id
     */
    public function confirmPurge($id): void
    {
        $product = $this->products->findDeletedById((int) $id);
        if ($product === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $this->renderPurge($product, null, $this->returnContext($query));
    }

    /**
     * @param string|int $id
     */
    public function permanentlyDelete($id): void
    {
        $productId = (int) $id;
        $data = $this->app->request()->data->getData();
        $returnContext = $this->returnContext($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $this->db->beginTransaction();
        try {
            $result = $this->products->permanentlyDeleteDeletedById($productId);
            if ($result === 'deleted') {
                $this->auditLog->recordDeletion($this->currentUserId(), 'product', $productId, true);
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
        if ($result === 'has_order_lines') {
            $product = $this->products->findDeletedById($productId);
            if ($product === null) {
                $this->renderNotFound();
                return;
            }
            $this->app->response()->status(422);
            $this->renderPurge(
                $product,
                'Ce produit figure dans l’historique des commandes et ne peut pas être supprimé définitivement.',
                $returnContext
            );
            return;
        }

        $this->app->redirect('/products/trash?' . $this->returnQuery($returnContext) . '&success=purged');
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->renderNotFound();
            return;
        }

        $query = $this->app->request()->query->getData();
        $returnContext = $this->returnContext($query);
        $this->renderForm(
            'Modifier un produit',
            '/products/' . (int) $id . '/update',
            $this->formValues($product),
            [],
            null,
            $returnContext
        );
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $productId = (int) $id;
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        $returnContext = $this->returnContext($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Modifier un produit',
                '/products/' . $productId . '/update',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.',
                $returnContext
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm(
                'Modifier un produit',
                '/products/' . $productId . '/update',
                $values,
                $errors,
                null,
                $returnContext
            );
            return;
        }

        if ($this->products->updateActiveById($productId, $this->modelValues($values)) === null) {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect($this->productListUrl($returnContext, 'updated'));
    }

    /**
     * @param array<string,mixed> $values
     * @param array<string,string> $errors
     * @param array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string} $returnContext
     */
    private function renderForm(
        string $title,
        string $action,
        array $values,
        array $errors,
        ?string $formError,
        array $returnContext
    ): void {
        $this->app->render('products/form', [
            'title' => $title,
            'action' => $action,
            'values' => $values,
            'errors' => $errors,
            'formError' => $formError,
            'categories' => $this->categories->all(),
            'csrfToken' => $this->csrf->get(),
            'returnContext' => $returnContext,
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    /**
     * @param array<string,mixed> $product
     * @param array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string} $returnContext
     */
    private function renderPurge(array $product, ?string $error, array $returnContext): void
    {
        $this->app->render('products/purge', [
            'product' => $product,
            'csrfToken' => $this->csrf->get(),
            'error' => $error,
            'returnContext' => $returnContext,
            'returnQuery' => $this->returnQuery($returnContext),
            'returnListQuery' => $this->returnListQuery($returnContext),
        ]);
    }

    /**
     * @return array{name:string,category_id:string,unit_price:string,stock_qty:string,is_available:string}
     */
    private function emptyValues(): array
    {
        return [
            'name' => '',
            'category_id' => '',
            'unit_price' => '',
            'stock_qty' => '0',
            'is_available' => '1',
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{name:string,category_id:string,unit_price:string,stock_qty:string,is_available:string}
     */
    private function formValues(array $data): array
    {
        return [
            'name' => $this->stringField($data, 'name'),
            'category_id' => $this->stringField($data, 'category_id'),
            'unit_price' => $this->stringField($data, 'unit_price'),
            'stock_qty' => $this->stringField($data, 'stock_qty'),
            'is_available' => $this->stringField($data, 'is_available'),
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    private function stringField(array $data, string $key): string
    {
        $value = $data[$key] ?? '';
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    /**
     * @param array<string,mixed> $query
     */
    private function queryField(array $query, string $key): string
    {
        $value = $query[$key] ?? '';
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    /**
     * @param array<string,mixed> $values
     * @return array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string}
     */
    private function returnContext(array $values): array
    {
        $search = substr($this->queryField($values, 'return_search'), 0, 120);
        $category = $this->queryField($values, 'return_category');
        $categoryId = filter_var($category, FILTER_VALIDATE_INT);
        if (!is_int($categoryId) || $categoryId < 1) {
            $category = '';
        }

        $availability = $this->queryField($values, 'return_availability');
        if (!in_array($availability, ['', '0', '1'], true)) {
            $availability = '';
        }

        $sortableColumns = ['name', 'category', 'unit_price', 'stock_qty', 'is_available'];
        $sort = $this->queryField($values, 'return_sort');
        if (!in_array($sort, $sortableColumns, true)) {
            $sort = 'name';
        }

        $direction = strtolower($this->queryField($values, 'return_direction'));
        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        return [
            'return_search' => $search,
            'return_category' => $category,
            'return_availability' => $availability,
            'return_sort' => $sort,
            'return_direction' => $direction,
        ];
    }

    /**
     * @param array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string} $context
     */
    private function returnQuery(array $context): string
    {
        return http_build_query($context, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string} $context
     */
    private function returnListQuery(array $context): string
    {
        return http_build_query([
            'search' => $context['return_search'],
            'category' => $context['return_category'],
            'availability' => $context['return_availability'],
            'sort' => $context['return_sort'],
            'direction' => $context['return_direction'],
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array{return_search:string,return_category:string,return_availability:string,return_sort:string,return_direction:string} $context
     */
    private function productListUrl(array $context, string $success): string
    {
        return '/products?' . $this->returnListQuery($context) . '&success=' . rawurlencode($success);
    }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/404');
    }

    /**
     * @param array{name:string,category_id:string,unit_price:string,stock_qty:string,is_available:string} $values
     * @return array<string,string>
     */
    private function validate(array $values): array
    {
        $errors = [];
        if (strlen($values['name']) < 2 || strlen($values['name']) > 120) {
            $errors['name'] = 'Saisissez un nom de 2 à 120 caractères.';
        }

        $categoryId = filter_var($values['category_id'], FILTER_VALIDATE_INT);
        if (!is_int($categoryId) || $categoryId < 1 || !$this->categories->existsById($categoryId)) {
            $errors['category_id'] = 'Sélectionnez une catégorie valide.';
        }

        $normalizedPrice = str_replace(',', '.', $values['unit_price']);
        if (preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $normalizedPrice) !== 1
            || !is_finite((float) $normalizedPrice)
        ) {
            $errors['unit_price'] = 'Saisissez un prix positif ou nul avec au maximum deux décimales.';
        }

        $stock = filter_var($values['stock_qty'], FILTER_VALIDATE_INT);
        if (!is_int($stock) || $stock < 0) {
            $errors['stock_qty'] = 'Le stock doit être un nombre entier positif ou nul.';
        }

        if (!in_array($values['is_available'], ['0', '1'], true)) {
            $errors['is_available'] = 'Choisissez un état de disponibilité valide.';
        }

        return $errors;
    }

    /**
     * @param array{name:string,category_id:string,unit_price:string,stock_qty:string,is_available:string} $values
     * @return array{category_id:int,name:string,unit_price:float,stock_qty:int,is_available:int}
     */
    private function modelValues(array $values): array
    {
        return [
            'category_id' => (int) $values['category_id'],
            'name' => $values['name'],
            'unit_price' => (float) str_replace(',', '.', $values['unit_price']),
            'stock_qty' => (int) $values['stock_qty'],
            'is_available' => (int) $values['is_available'],
        ];
    }

    private function currentRole(): string
    {
        $user = $this->app->get('auth.user');
        return is_array($user) && isset($user['role']) && is_string($user['role'])
            ? $user['role']
            : '';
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
