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
        string $direction = 'asc'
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
}
