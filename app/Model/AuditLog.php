<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use flight\database\SimplePdo;
use flight\util\Collection;
use InvalidArgumentException;
use RuntimeException;

/** Audit event persistence and read-only journal queries. */
class AuditLog extends ActiveRecord
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $databaseConnection)
    {
        parent::__construct($databaseConnection, 'audit_logs');
        $this->db = $databaseConnection;
    }

    public function recordLoginFailure(): void
    {
        $this->writeEvent(null, 'LOGIN_FAILED', 'authentication', null, ['reason' => 'invalid_credentials']);
    }

    public function recordDeletion(int $actorId, string $entityType, int $entityId, bool $permanent): void
    {
        if ($actorId < 1 || !in_array($entityType, ['customer', 'category', 'product'], true) || $entityId < 1) {
            throw new InvalidArgumentException('Invalid audit deletion target.');
        }

        $this->writeEvent(
            $actorId,
            $permanent ? 'PERMANENT_DELETE' : 'SOFT_DELETE',
            $entityType,
            $entityId,
            null
        );
    }

    public function recordRoleChange(
        int $actorId,
        int $targetUserId,
        string $previousRole,
        string $newRole
    ): void {
        $roles = ['visitor', 'user', 'manager', 'admin'];
        if ($actorId < 1 || $targetUserId < 1
            || !in_array($previousRole, $roles, true)
            || !in_array($newRole, $roles, true)
        ) {
            throw new InvalidArgumentException('Invalid audit role change.');
        }

        $this->writeEvent($actorId, 'ROLE_CHANGED', 'user', $targetUserId, [
            'previous_role' => $previousRole,
            'new_role' => $newRole,
        ]);
    }

    /**
     * @param array{action?:string,user_id?:int,from_date?:string,to_date?:string} $filters
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int}
     */
    public function page(array $filters, int $page, int $pageSize): array
    {
        if ($page < 1 || $pageSize < 1) {
            throw new InvalidArgumentException('Audit journal pagination values must be positive.');
        }

        $where = [];
        $params = [];

        if (isset($filters['action']) && $filters['action'] !== '') {
            $where[] = 'a.action = ?';
            $params[] = $filters['action'];
        }
        if (isset($filters['user_id'])) {
            $where[] = 'a.user_id = ?';
            $params[] = $filters['user_id'];
        }
        if (isset($filters['from_date'])) {
            $where[] = 'a.created_at >= ?';
            $params[] = $filters['from_date'] . ' 00:00:00';
        }
        if (isset($filters['to_date'])) {
            $where[] = 'a.created_at <= ?';
            $params[] = $filters['to_date'] . ' 23:59:59';
        }

        $condition = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM audit_logs a' . $condition,
            $params
        );
        $totalPages = max(1, (int) ceil($total / $pageSize));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $pageSize;
        $rows = $this->db->fetchAll(
            'SELECT a.id, a.user_id, a.action, a.entity_type, a.entity_id, a.details, a.created_at,
                    u.full_name AS user_name, u.email AS user_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id' . $condition . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [$pageSize, $offset])
        );

        return [
            'rows' => $this->normalizeRows($rows),
            'total' => $total,
            'page' => $page,
        ];
    }

    /** @return array<int,string> */
    public function actions(): array
    {
        $rows = $this->db->fetchAll('SELECT DISTINCT action FROM audit_logs ORDER BY action');
        $actions = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : $row;
            $actions[] = (string) $data['action'];
        }
        return $actions;
    }

    /** @return array<int,array{id:int,full_name:string,email:string}> */
    public function usersForFilter(): array
    {
        $rows = $this->db->fetchAll('SELECT id, full_name, email FROM users ORDER BY full_name, id');
        $users = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : $row;
            $users[] = [
                'id' => (int) $data['id'],
                'full_name' => (string) $data['full_name'],
                'email' => (string) $data['email'],
            ];
        }
        return $users;
    }

    /**
     * @param int|null $actorId
     * @param array<string,string>|null $details
     */
    private function writeEvent(
        ?int $actorId,
        string $action,
        string $entityType,
        ?int $entityId,
        ?array $details
    ): void {
        $encodedDetails = null;
        if ($details !== null) {
            $encodedDetails = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (!is_string($encodedDetails)) {
                throw new RuntimeException('Unable to encode audit event details.');
            }
        }

        $this->db->runQuery(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details)
             VALUES (?, ?, ?, ?, ?)',
            [$actorId, $action, $entityType, $entityId, $encodedDetails]
        );
    }

    /**
     * @param array<int,Collection|array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function normalizeRows(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $normalized[] = $row instanceof Collection ? $row->getData() : $row;
        }
        return $normalized;
    }
}
