<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Order;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class OrderStatusHistoryTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Order */
    private $orders;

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
            'CREATE TABLE customers (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                phone TEXT NULL,
                email TEXT NULL,
                deleted_at TEXT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE products (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                unit_price REAL NOT NULL,
                stock_qty INTEGER NOT NULL,
                is_available INTEGER NOT NULL,
                deleted_at TEXT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                order_type TEXT NOT NULL,
                status TEXT NOT NULL,
                pickup_date TEXT NOT NULL,
                total_amount REAL NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            'CREATE TABLE order_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity INTEGER NOT NULL,
                unit_price REAL NOT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE orders_status_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                old_status TEXT NULL,
                new_status TEXT NOT NULL,
                user_id INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            "INSERT INTO users (id, full_name, email, role) VALUES
             (1, 'Gestionnaire Test', 'manager@example.local', 'manager'),
             (2, 'Employé Test', 'employee@example.local', 'user')"
        );
        $this->db->exec(
            "INSERT INTO customers (id, full_name) VALUES (1, 'Client Test')"
        );
        $this->db->exec(
            "INSERT INTO products (id, name, unit_price, stock_qty, is_available)
             VALUES (1, 'Croissant', 2500, 20, 1)"
        );
        $this->orders = new Order($this->db);
    }

    public function testCreationRecordsDraftAndAllowedTransitionIsTransactional(): void
    {
        $orderId = $this->orders->create(
            1,
            2,
            'boutique',
            '2026-12-18 10:00:00',
            null,
            [['product_id' => 1, 'quantity' => 2]]
        );

        self::assertTrue($this->orders->changeStatus($orderId, 1, true, 'en_attente'));
        self::assertTrue($this->orders->changeStatus($orderId, 1, true, 'en_preparation'));
        self::assertFalse($this->orders->changeStatus($orderId, 2, false, 'prete'));

        $history = $this->orders->findForUser($orderId, 2, true);
        self::assertNotNull($history);
        self::assertSame('en_preparation', $history['status']);
        self::assertCount(3, $history['status_history']);
        self::assertNull($history['status_history'][0]['old_status']);
        self::assertSame('draft', $history['status_history'][0]['new_status']);
        self::assertSame('draft', $history['status_history'][1]['old_status']);
        self::assertSame('en_attente', $history['status_history'][1]['new_status']);
        self::assertSame('en_attente', $history['status_history'][2]['old_status']);
        self::assertSame('en_preparation', $history['status_history'][2]['new_status']);
    }

    public function testUnauthorizedTransitionKeepsStatusAndHistory(): void
    {
        $orderId = $this->orders->create(
            1,
            2,
            'boutique',
            '2026-12-18 10:00:00',
            null,
            [['product_id' => 1, 'quantity' => 1]]
        );

        self::assertFalse($this->orders->changeStatus($orderId, 2, false, 'en_attente'));
        $history = $this->orders->findForUser($orderId, 2, false);
        self::assertNotNull($history);
        self::assertSame('draft', $history['status']);
        self::assertCount(1, $history['status_history']);
    }

    public function testEmployeeCanCancelOwnDraftAndHistoryRecordsActor(): void
    {
        $orderId = $this->orders->create(
            1,
            2,
            'boutique',
            '2026-12-18 10:00:00',
            null,
            [['product_id' => 1, 'quantity' => 1]]
        );

        self::assertTrue($this->orders->changeStatus($orderId, 2, false, 'annulee'));
        $history = $this->orders->findForUser($orderId, 2, false);
        self::assertNotNull($history);
        self::assertCount(2, $history['status_history']);
        self::assertSame(2, (int) $history['status_history'][1]['user_id']);
        self::assertSame('Employé Test', $history['status_history'][1]['user_name']);
    }

    public function testMissingHistoryTableRollsBackStatusChange(): void
    {
        $orderId = $this->orders->create(
            1,
            2,
            'boutique',
            '2026-12-18 10:00:00',
            null,
            [['product_id' => 1, 'quantity' => 1]]
        );
        $this->db->exec('DROP TABLE orders_status_history');

        $this->expectException(\PDOException::class);
        $this->orders->changeStatus($orderId, 1, true, 'en_attente');
    }
}
