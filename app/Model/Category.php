<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * ActiveRecord model for product categories.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $deleted_at
 */
class Category extends ActiveRecord
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $databaseConnection)
    {
        parent::__construct($databaseConnection, 'categories');
        $this->db = $databaseConnection;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function allWithProductCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT c.id, c.name, c.description, COUNT(p.id) AS product_count
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL
             WHERE c.deleted_at IS NULL
             GROUP BY c.id, c.name, c.description
             ORDER BY c.name ASC, c.id ASC'
        );

        $categories = [];
        foreach ($rows as $row) {
            $categories[] = is_array($row) ? $row : $row->getData();
        }

        return $categories;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function deletedWithProductCounts(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT c.id, c.name, c.description, c.deleted_at, COUNT(p.id) AS product_count
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id
             WHERE c.deleted_at IS NOT NULL
             GROUP BY c.id, c.name, c.description, c.deleted_at
             ORDER BY c.deleted_at DESC, c.id DESC'
        );

        $categories = [];
        foreach ($rows as $row) {
            $categories[] = is_array($row) ? $row : $row->getData();
        }

        return $categories;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        $query = new self($this->db);
        $records = $query->isNull('deleted_at')->orderByColumn('name', 'ASC')->findAll();

        $categories = [];
        foreach ($records as $record) {
            if ($record instanceof self) {
                $categories[] = $record->getData();
            }
        }

        return $categories;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        $record = new self($this->db);
        $record->isNull('deleted_at')->eq('id', $id)->find();

        return $record->isHydrated() ? $record->getData() : null;
    }

    public function existsById(int $id): bool
    {
        return $this->db->fetchRow(
            'SELECT id FROM categories WHERE id = ? AND deleted_at IS NULL',
            [$id]
        ) !== null;
    }

    public function hasActiveProducts(int $id): bool
    {
        return $this->db->fetchRow(
            'SELECT id FROM products WHERE category_id = ? AND deleted_at IS NULL',
            [$id]
        ) !== null;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM categories WHERE LOWER(name) = LOWER(?)';
        $params = [$name];

        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return $this->db->fetchRow($sql, $params) !== null;
    }

    /**
     * @param array{name:string,description:string|null} $data
     * @return array<string,mixed>
     */
    public function createCategory(array $data): array
    {
        $record = new self($this->db);
        $record->copyFrom($data)->insert();

        return $record->getData();
    }

    /**
     * @param array{name:string,description:string|null} $data
     * @return array<string,mixed>|null
     */
    public function updateById(int $id, array $data): ?array
    {
        $record = new self($this->db);
        $record->isNull('deleted_at')->eq('id', $id)->find();
        if (!$record->isHydrated()) {
            return null;
        }

        $record->copyFrom($data)->update();
        return $record->getData();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findDeletedById(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT id, name, description, deleted_at
             FROM categories
             WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        );

        return $row === null ? null : $row->getData();
    }

    /**
     * @return string deleted, not_found, or has_active_products
     */
    public function softDeleteActiveById(int $id): string
    {
        $statement = $this->db->runQuery(
            'UPDATE categories
             SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM products
                   WHERE products.category_id = categories.id AND products.deleted_at IS NULL
               )',
            [$id]
        );
        if ($statement->rowCount() > 0) {
            return 'deleted';
        }

        return $this->findById($id) === null ? 'not_found' : 'has_active_products';
    }

    public function restoreDeletedById(int $id): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE categories SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        );

        return $statement->rowCount() > 0;
    }

    /**
     * @return string deleted, not_found, or has_products
     */
    public function permanentlyDeleteDeletedById(int $id): string
    {
        if ($this->findDeletedById($id) === null) {
            return 'not_found';
        }
        $statement = $this->db->runQuery(
            'DELETE FROM categories
             WHERE id = ? AND deleted_at IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM products WHERE category_id = categories.id)',
            [$id]
        );
        if ($statement->rowCount() > 0) {
            return 'deleted';
        }

        return $this->db->fetchRow(
            'SELECT id FROM categories WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) === null ? 'not_found' : 'has_products';
    }
}
