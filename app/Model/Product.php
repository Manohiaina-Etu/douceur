<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * ActiveRecord model for bakery products.
 *
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property float $unit_price
 * @property int $stock_qty
 * @property int $is_available
 * @property string|null $deleted_at
 * @property string $created_at
 */
class Product extends ActiveRecord
{
    public const LOW_STOCK_THRESHOLD = 5;

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $databaseConnection)
    {
        parent::__construct($databaseConnection, 'products');
        $this->db = $databaseConnection;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function allActiveWithCategories(
        ?string $search = null,
        ?int $categoryId = null,
        ?int $availability = null,
        string $sort = 'name',
        string $direction = 'asc',
        bool $lowStockOnly = false
    ): array
    {
        $sortColumns = [
            'name' => 'p.name',
            'category' => 'c.name',
            'unit_price' => 'p.unit_price',
            'stock_qty' => 'p.stock_qty',
            'is_available' => 'p.is_available',
        ];
        $orderBy = $sortColumns[$sort] ?? $sortColumns['name'];
        $orderDirection = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';
        $sql = 'SELECT p.id, p.category_id, p.name, p.unit_price, p.stock_qty,
                       p.is_available, p.created_at, c.name AS category_name
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE p.deleted_at IS NULL';
        $params = [];

        if ($search !== null && $search !== '') {
            $sql .= ' AND (p.name LIKE ? OR c.name LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        if ($categoryId !== null) {
            $sql .= ' AND p.category_id = ?';
            $params[] = $categoryId;
        }

        if ($availability !== null) {
            $sql .= ' AND p.is_available = ?';
            $params[] = $availability;
        }

        if ($lowStockOnly) {
            $sql .= ' AND p.stock_qty <= ?';
            $params[] = self::LOW_STOCK_THRESHOLD;
        }

        $rows = $this->db->fetchAll(
            $sql . ' ORDER BY ' . $orderBy . ' ' . $orderDirection . ', p.id ASC',
            $params
        );

        $products = [];
        foreach ($rows as $row) {
            $products[] = is_array($row) ? $row : $row->getData();
        }

        return $products;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT p.id, p.category_id, p.name, p.unit_price, p.stock_qty,
                    p.is_available, p.created_at, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.deleted_at IS NULL',
            [$id]
        );

        return $row === null ? null : $row->getData();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findDeletedWithCategories(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, p.name, p.deleted_at, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.deleted_at IS NOT NULL
             ORDER BY p.deleted_at DESC, p.id DESC'
        );

        $products = [];
        foreach ($rows as $row) {
            $products[] = is_array($row) ? $row : $row->getData();
        }

        return $products;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findDeletedById(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT p.id, p.category_id, p.name, p.deleted_at, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             WHERE p.id = ? AND p.deleted_at IS NOT NULL',
            [$id]
        );

        return $row === null ? null : $row->getData();
    }

    /**
     * @param array{category_id:int,name:string,unit_price:float,stock_qty:int,is_available:int} $data
     * @return array<string,mixed>
     */
    public function createProduct(array $data): array
    {
        $record = new self($this->db);
        $record->copyFrom($data)->insert();

        return $record->getData();
    }

    /**
     * @param array{category_id:int,name:string,unit_price:float,stock_qty:int,is_available:int} $data
     * @return array<string,mixed>|null
     */
    public function updateActiveById(int $id, array $data): ?array
    {
        $record = new self($this->db);
        $record->isNull('deleted_at')->eq('id', $id)->find();
        if (!$record->isHydrated()) {
            return null;
        }

        $record->copyFrom($data)->update();
        return $this->findActiveById($id);
    }

    public function softDeleteActiveById(int $id): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE products SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        return $statement->rowCount() > 0;
    }

    /**
     * @return string restored, not_found, or category_deleted
     */
    public function restoreDeletedById(int $id): string
    {
        if ($this->findDeletedById($id) === null) {
            return 'not_found';
        }

        $statement = $this->db->runQuery(
            'UPDATE products
             SET deleted_at = NULL
             WHERE id = ? AND deleted_at IS NOT NULL
               AND EXISTS (
                   SELECT 1 FROM categories
                   WHERE categories.id = products.category_id AND categories.deleted_at IS NULL
               )',
            [$id]
        );
        if ($statement->rowCount() > 0) {
            return 'restored';
        }

        return $this->db->fetchRow(
            'SELECT id FROM products WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) === null ? 'not_found' : 'category_deleted';
    }

    /**
     * @return string deleted, not_found, or has_order_lines
     */
    public function permanentlyDeleteDeletedById(int $id): string
    {
        if ($this->findDeletedById($id) === null) {
            return 'not_found';
        }
        $statement = $this->db->runQuery(
            'DELETE FROM products
             WHERE id = ? AND deleted_at IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM order_lines WHERE product_id = products.id)',
            [$id]
        );
        if ($statement->rowCount() > 0) {
            return 'deleted';
        }

        return $this->db->fetchRow(
            'SELECT id FROM products WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) === null ? 'not_found' : 'has_order_lines';
    }
}
