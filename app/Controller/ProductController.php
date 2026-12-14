<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\Product;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;

class ProductController
{
    /** @var Engine */
    private $app;

    /** @var Product */
    private $products;

    /** @var Category */
    private $categories;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, SimplePdo $db, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->products = new Product($db);
        $this->categories = new Category($db);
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

        $this->app->render('products/trash', [
            'products' => $this->products->findDeletedWithCategories(),
            'success' => is_string($successKey) ? ($messages[$successKey] ?? null) : null,
            'csrfToken' => $this->csrf->get(),
            'role' => $this->currentRole(),
        ]);
    }

    public function createForm(): void
    {
        $this->renderForm('Créer un produit', '/products', $this->emptyValues(), [], null);
    }

    public function create(): void
    {
        $data = $this->app->request()->data->getData();
        $values = $this->formValues($data);
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Créer un produit',
                '/products',
                $values,
                [],
                'La session du formulaire a expiré. Réessayez.'
            );
            return;
        }

        $errors = $this->validate($values);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm('Créer un produit', '/products', $values, $errors, null);
            return;
        }

        $this->products->createProduct($this->modelValues($values));
        $this->app->redirect('/products?success=created');
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->app->halt(404, 'Produit introuvable.', false);
            return;
        }

        $this->app->render('products/show', [
            'product' => $product,
            'role' => $this->currentRole(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->app->halt(404, 'Produit introuvable.', false);
            return;
        }

        $this->app->render('products/delete', [
            'product' => $product,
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
        if (!$this->products->softDeleteActiveById((int) $id)) {
            $this->app->halt(404, 'Produit introuvable.', false);
            return;
        }

        $this->app->redirect('/products?success=deleted');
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

        $result = $this->products->restoreDeletedById((int) $id);
        if ($result === 'not_found') {
            $this->app->halt(404, 'Produit archivé introuvable.', false);
            return;
        }
        if ($result === 'category_deleted') {
            $this->app->halt(409, 'Restaurez d’abord la catégorie liée à ce produit.', false);
            return;
        }

        $this->app->redirect('/products/trash?success=restored');
    }

    /**
     * @param string|int $id
     */
    public function confirmPurge($id): void
    {
        $product = $this->products->findDeletedById((int) $id);
        if ($product === null) {
            $this->app->halt(404, 'Produit archivé introuvable.', false);
            return;
        }

        $this->renderPurge($product, null);
    }

    /**
     * @param string|int $id
     */
    public function permanentlyDelete($id): void
    {
        $productId = (int) $id;
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $result = $this->products->permanentlyDeleteDeletedById($productId);
        if ($result === 'not_found') {
            $this->app->halt(404, 'Produit archivé introuvable.', false);
            return;
        }
        if ($result === 'has_order_lines') {
            $product = $this->products->findDeletedById($productId);
            if ($product === null) {
                $this->app->halt(404, 'Produit archivé introuvable.', false);
                return;
            }
            $this->app->response()->status(422);
            $this->renderPurge(
                $product,
                'Ce produit figure dans l’historique des commandes et ne peut pas être supprimé définitivement.'
            );
            return;
        }

        $this->app->redirect('/products/trash?success=purged');
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        $product = $this->products->findActiveById((int) $id);
        if ($product === null) {
            $this->app->halt(404, 'Produit introuvable.', false);
            return;
        }

        $this->renderForm(
            'Modifier un produit',
            '/products/' . (int) $id . '/update',
            $this->formValues($product),
            [],
            null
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
        if (!$this->csrf->isValid($this->stringField($data, 'csrf_token'))) {
            $this->app->response()->status(403);
            $this->renderForm(
                'Modifier un produit',
                '/products/' . $productId . '/update',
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
                'Modifier un produit',
                '/products/' . $productId . '/update',
                $values,
                $errors,
                null
            );
            return;
        }

        if ($this->products->updateActiveById($productId, $this->modelValues($values)) === null) {
            $this->app->halt(404, 'Produit introuvable.', false);
            return;
        }

        $this->app->redirect('/products?success=updated');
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
        $this->app->render('products/form', [
            'title' => $title,
            'action' => $action,
            'values' => $values,
            'errors' => $errors,
            'formError' => $formError,
            'categories' => $this->categories->all(),
            'csrfToken' => $this->csrf->get(),
        ]);
    }

    /**
     * @param array<string,mixed> $product
     */
    private function renderPurge(array $product, ?string $error): void
    {
        $this->app->render('products/purge', [
            'product' => $product,
            'csrfToken' => $this->csrf->get(),
            'error' => $error,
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
}
