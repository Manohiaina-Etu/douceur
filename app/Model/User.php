<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;
use flight\util\Collection;

/** User persistence operations needed by administrator role management. */
class User extends ActiveRecord
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $databaseConnection)
    {
        parent::__construct($databaseConnection, 'users');
        $this->db = $databaseConnection;
    }

    /** @return array<int,array<string,mixed>> */
    public function allForAdministration(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, full_name, email, role, is_active FROM users ORDER BY full_name, id'
        );
        $users = [];
        foreach ($rows as $row) {
            $users[] = $row instanceof Collection ? $row->getData() : $row;
        }
        return $users;
    }

    /** @return array{role:string,is_active:int}|null */
    public function roleState(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT role, is_active FROM users WHERE id = ?',
            [$id]
        );
        if ($row === null) {
            return null;
        }

        $data = $row->getData();
        return [
            'role' => (string) $data['role'],
            'is_active' => (int) $data['is_active'],
        ];
    }

    public function countActiveAdministrators(): int
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM users WHERE role = ? AND is_active = 1',
            ['admin']
        );
    }

    public function updateRole(int $id, string $role): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE users SET role = ? WHERE id = ?',
            [$role, $id]
        );
        return $statement->rowCount() > 0;
    }
}
