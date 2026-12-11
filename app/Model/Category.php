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
    public function all(): array
    {
        $query = new self($this->db);
        $records = $query->orderByColumn('name', 'ASC')->findAll();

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
        $record->find($id);

        return $record->isHydrated() ? $record->getData() : null;
    }

    public function existsById(int $id): bool
    {
        return $this->db->fetchRow(
            'SELECT id FROM categories WHERE id = ?',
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
        $record->find($id);
        if (!$record->isHydrated()) {
            return null;
        }

        $record->copyFrom($data)->update();
        return $record->getData();
    }
}
