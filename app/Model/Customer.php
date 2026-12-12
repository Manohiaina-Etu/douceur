<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * ActiveRecord model and focused persistence operations for customers.
 *
 * @property int $id
 * @property string $full_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $notes
 * @property string|null $deleted_at
 * @property string $created_at
 */
class Customer extends ActiveRecord
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $databaseConnection)
    {
        parent::__construct($databaseConnection, 'customers');
        $this->db = $databaseConnection;
    }

    public function countActive(): int
    {
        $query = new self($this->db);
        return $query->isNull('deleted_at')->count();
    }

    public function countDeleted(): int
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM customers WHERE deleted_at IS NOT NULL'
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findActivePage(int $page, int $pageSize): array
    {
        $query = new self($this->db);
        $records = $query->isNull('deleted_at')
            ->orderByColumn('id', 'ASC')
            ->limit($pageSize)
            ->offset(($page - 1) * $pageSize)
            ->findAll();

        $customers = [];
        foreach ($records as $record) {
            if ($record instanceof self) {
                $customers[] = $record->getData();
            }
        }

        return $customers;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $record = new self($this->db);
        $record->isNull('deleted_at')->eq('id', $id)->find();

        return $record->isHydrated() ? $record->getData() : null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findDeletedPage(int $page, int $pageSize): array
    {
        $offset = ($page - 1) * $pageSize;
        $rows = $this->db->fetchAll(
            'SELECT id, full_name, phone, email, notes, deleted_at
             FROM customers
             WHERE deleted_at IS NOT NULL
             ORDER BY deleted_at DESC, id DESC
             LIMIT ' . $pageSize . ' OFFSET ' . $offset
        );

        $customers = [];
        foreach ($rows as $row) {
            $customers[] = is_array($row) ? $row : $row->getData();
        }

        return $customers;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findDeletedById(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT id, full_name, phone, email, notes, deleted_at
             FROM customers
             WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        );

        return $row === null ? null : $row->getData();
    }

    /**
     * @param array{full_name:string,phone:string|null,email:string|null,notes:string|null} $data
     * @return array<string,mixed>
     */
    public function createCustomer(array $data): array
    {
        $record = new self($this->db);
        $record->copyFrom($data)->insert();

        return $record->getData();
    }

    /**
     * @param array{full_name:string,phone:string|null,email:string|null,notes:string|null} $data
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
        return $record->getData();
    }

    public function softDeleteActiveById(int $id): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE customers SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        return $statement->rowCount() > 0;
    }

    public function restoreDeletedById(int $id): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE customers SET deleted_at = NULL WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        );

        return $statement->rowCount() > 0;
    }

    /**
     * @return string deleted, not_found, or in_use
     */
    public function permanentlyDeleteDeletedById(int $id): string
    {
        if ($this->findDeletedById($id) === null) {
            return 'not_found';
        }

        $statement = $this->db->runQuery(
            'DELETE FROM customers
             WHERE id = ? AND deleted_at IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM orders WHERE customer_id = customers.id)',
            [$id]
        );
        if ($statement->rowCount() > 0) {
            return 'deleted';
        }

        return $this->db->fetchRow(
            'SELECT id FROM customers WHERE id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) === null ? 'not_found' : 'in_use';
    }
}
