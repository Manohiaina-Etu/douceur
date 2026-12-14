<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Order;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class OrderModelTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var Order */
    private $orders;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_orders_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]));
        $this->db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, full_name TEXT)');
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT)');
        $this->db->exec("INSERT INTO customers (id,full_name) VALUES (1,'Client')");
        $this->db->exec("INSERT INTO users (id,full_name) VALUES (7,'Employé'),(8,'Gestionnaire')");
        $this->db->exec('CREATE TABLE orders (
            id INTEGER PRIMARY KEY, customer_id INTEGER, user_id INTEGER, status TEXT,
            pickup_date TEXT, created_at TEXT, total_amount REAL
        )');
        $this->db->exec("INSERT INTO orders (id,customer_id,user_id,status,pickup_date,created_at,total_amount) VALUES
            (1,1,7,'en_attente','2026-12-14 08:00:00','2026-12-13 08:00:00',1000),
            (2,1,8,'en_preparation','2026-12-14 09:00:00','2026-12-13 09:00:00',1000),
            (3,1,7,'livree','2026-12-14 07:00:00','2026-12-13 07:00:00',1000),
            (4,1,7,'annulee','2026-12-14 06:00:00','2026-12-13 06:00:00',1000),
            (5,1,7,'draft','2026-12-14 05:00:00','2026-12-13 05:00:00',1000),
            (6,1,7,'en_preparation','2026-12-15 08:00:00','2026-12-13 04:00:00',1000)");
        $this->orders = new Order($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->orders, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testOverdueListExcludesFinishedDraftAndFutureOrdersAndRespectsUserScope(): void
    {
        $userOrders = $this->orders->allForUser(7, false, '2026-12-14 12:00:00');
        $allOrders = $this->orders->allForUser(7, true, '2026-12-14 12:00:00');

        self::assertSame([1], array_map('intval', array_column($userOrders, 'id')));
        self::assertSame([2, 1], array_map('intval', array_column($allOrders, 'id')));
    }
}
