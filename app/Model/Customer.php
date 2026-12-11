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
        $record = new self($this->db);
        $record->isNull('deleted_at')->eq('id', $id)->find();
        if (!$record->isHydrated()) {
            return false;
        }

        $record->updateAttribute('deleted_at', date('Y-m-d H:i:s'));
        return true;
    }
}
