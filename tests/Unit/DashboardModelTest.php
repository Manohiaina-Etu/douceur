<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Dashboard;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class DashboardModelTest extends TestCase
{
    /** @var string */ private $dbPath;
    /** @var SimplePdo */ private $db;
    /** @var Dashboard */ private $dashboard;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_dashboard_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config(['database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath]]));
        $this->db->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, total_amount REAL, created_at TEXT)");
        $this->db->exec("INSERT INTO orders (id,user_id,status,total_amount,created_at) VALUES
            (1,7,'livree',12000,'2026-12-14 08:00:00'),
            (2,7,'en_attente',8000,'2026-12-14 09:00:00'),
            (3,7,'annulee',5000,'2026-12-14 10:00:00'),
            (4,8,'livree',9000,'2026-12-14 11:00:00')");
        $this->dashboard = new Dashboard($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->dashboard, $this->db);
        if (is_file($this->dbPath)) unlink($this->dbPath);
    }

    public function testMetricsExcludeCancelledOrdersAndRespectUserScope(): void
    {
        $metrics = $this->dashboard->metrics('2026-12-14', '2026-12-14', 7, false);
        self::assertSame(3, $metrics['order_count']);
        self::assertSame(20000.0, $metrics['revenue']);
        self::assertSame(1, $metrics['pending_count']);
    }

    public function testManagerMetricsIncludeAllUsers(): void
    {
        $metrics = $this->dashboard->metrics('2026-12-14', '2026-12-14', 7, true);
        self::assertSame(4, $metrics['order_count']);
        self::assertSame(29000.0, $metrics['revenue']);
    }
}
