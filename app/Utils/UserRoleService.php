<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\AuditLog;
use App\Model\User;
use flight\database\SimplePdo;
use InvalidArgumentException;
use Throwable;

class UserRoleService
{
    /** @var SimplePdo */
    private $db;

    /** @var User */
    private $users;

    /** @var AuditLog */
    private $auditLog;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
        $this->users = new User($db);
        $this->auditLog = new AuditLog($db);
    }

    /**
     * @return string changed, unchanged, not_found, self_change, last_admin
     */
    public function changeRole(int $actorId, int $targetId, string $newRole): string
    {
        if (!in_array($newRole, ['visitor', 'user', 'manager', 'admin'], true)) {
            throw new InvalidArgumentException('Invalid user role.');
        }
        if ($actorId === $targetId) {
            return 'self_change';
        }

        $this->db->beginTransaction();
        try {
            $target = $this->users->roleState($targetId);
            if ($target === null) {
                $this->db->rollBack();
                return 'not_found';
            }
            if ($target['role'] === $newRole) {
                $this->db->commit();
                return 'unchanged';
            }
            if ($target['role'] === 'admin' && $newRole !== 'admin'
                && $target['is_active'] === 1
                && $this->users->countActiveAdministrators() <= 1
            ) {
                $this->db->rollBack();
                return 'last_admin';
            }

            if (!$this->users->updateRole($targetId, $newRole)) {
                $this->db->rollBack();
                return 'not_found';
            }

            $this->auditLog->recordRoleChange($actorId, $targetId, $target['role'], $newRole);
            $this->db->commit();
            return 'changed';
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }
}
