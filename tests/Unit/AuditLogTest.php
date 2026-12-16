<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\AuditLog;
use App\Utils\UserRoleService;
use flight\database\SimplePdo;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class AuditLogTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL,
                role TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->db->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                action TEXT NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NULL,
                details TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            )'
        );
        $this->db->exec(
            "INSERT INTO users (id, full_name, email, role, is_active) VALUES
             (1, 'Admin Test', 'admin@example.local', 'admin', 1),
             (2, 'User Test', 'user@example.local', 'user', 1)"
        );
    }

    public function testLoginFailureStoresNoAccountIdentifierOrCredentials(): void
    {
        $auditLog = new AuditLog($this->db);
        $auditLog->recordLoginFailure();

        $row = $this->db->fetchRow('SELECT user_id, action, entity_type, details FROM audit_logs');
        self::assertNotNull($row);
        $event = $row->getData();
        self::assertNull($event['user_id']);
        self::assertSame('LOGIN_FAILED', $event['action']);
        self::assertSame('authentication', $event['entity_type']);
        self::assertSame(['reason' => 'invalid_credentials'], json_decode($event['details'], true));
        self::assertStringNotContainsString('example.local', $event['details']);
        self::assertStringNotContainsString('password', $event['details']);
        self::assertStringNotContainsString('token', $event['details']);
    }

    public function testDeletionAndRoleChangesHaveOnlyNonSensitiveDetails(): void
    {
        $auditLog = new AuditLog($this->db);
        $auditLog->recordDeletion(1, 'product', 8, false);
        $auditLog->recordDeletion(1, 'product', 8, true);
        $auditLog->recordRoleChange(1, 2, 'user', 'manager');

        $rows = $this->db->fetchAll('SELECT action, details FROM audit_logs ORDER BY id');
        $softDelete = $this->rowData($rows[0]);
        $permanentDelete = $this->rowData($rows[1]);
        $roleChange = $this->rowData($rows[2]);
        self::assertSame('SOFT_DELETE', $softDelete['action']);
        self::assertNull($softDelete['details']);
        self::assertSame('PERMANENT_DELETE', $permanentDelete['action']);
        self::assertNull($permanentDelete['details']);
        self::assertSame('ROLE_CHANGED', $roleChange['action']);
        self::assertSame(
            ['previous_role' => 'user', 'new_role' => 'manager'],
            json_decode($roleChange['details'], true)
        );
    }

    public function testJournalPageAppliesActionAndUserFiltersBeforePagination(): void
    {
        $auditLog = new AuditLog($this->db);
        $auditLog->recordDeletion(1, 'customer', 1, false);
        $auditLog->recordDeletion(1, 'category', 2, false);
        $auditLog->recordDeletion(2, 'product', 3, false);

        $page = $auditLog->page(['action' => 'SOFT_DELETE', 'user_id' => 1], 2, 1);

        self::assertSame(2, $page['total']);
        self::assertCount(1, $page['rows']);
        self::assertSame('customer', $page['rows'][0]['entity_type']);
    }

    public function testJournalDateFilterCoversTheEntireSelectedDay(): void
    {
        $auditLog = new AuditLog($this->db);
        $auditLog->recordDeletion(1, 'customer', 1, false);
        $auditLog->recordDeletion(1, 'category', 2, false);
        $this->db->runQuery(
            'UPDATE audit_logs SET created_at = ? WHERE id = 1',
            ['2026-04-15 00:00:00']
        );
        $this->db->runQuery(
            'UPDATE audit_logs SET created_at = ? WHERE id = 2',
            ['2026-04-15 23:59:59']
        );

        $page = $auditLog->page(['from_date' => '2026-04-15', 'to_date' => '2026-04-15'], 1, 10);

        self::assertSame(2, $page['total']);
    }

    public function testRoleChangeAndAuditRecordAreAtomicAndProtectTheLastAdministrator(): void
    {
        $service = new UserRoleService($this->db);

        self::assertSame('changed', $service->changeRole(1, 2, 'manager'));
        self::assertSame('manager', $this->db->fetchField('SELECT role FROM users WHERE id = 2'));
        self::assertSame(
            1,
            (int) $this->db->fetchField("SELECT COUNT(*) FROM audit_logs WHERE action = 'ROLE_CHANGED'")
        );
        self::assertSame('last_admin', $service->changeRole(2, 1, 'user'));
        self::assertSame('admin', $this->db->fetchField('SELECT role FROM users WHERE id = 1'));
        self::assertSame('self_change', $service->changeRole(1, 1, 'user'));
    }

    public function testFailedAuditInsertRollsBackRoleChange(): void
    {
        $this->db->exec('DROP TABLE audit_logs');
        $service = new UserRoleService($this->db);

        try {
            $service->changeRole(1, 2, 'manager');
            self::fail('A failed audit insert must abort the role change.');
        } catch (\PDOException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }

        self::assertSame('user', $this->db->fetchField('SELECT role FROM users WHERE id = 2'));
    }
    /**
     * @param Collection|array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function rowData($row): array
    {
        return $row instanceof Collection ? $row->getData() : $row;
    }
}
