<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CategoryController;
use App\Controller\CustomerController;
use App\Controller\ProductController;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;
use PDOException;

class DeletionAuditControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var CsrfToken */
    private $csrf;

    /** @var string */
    private $sessionPath;

    /** @var string */
    private $csrfToken;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->sessionPath = sys_get_temp_dir() . '/douceur_audit_sessions_' . uniqid('', true);
        $session = new Session(['test_mode' => true, 'save_path' => $this->sessionPath]);
        $this->csrf = new CsrfToken($session);
        $this->csrfToken = $this->csrf->get();
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL, email TEXT NOT NULL, role TEXT NOT NULL, is_active INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NULL, action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id INTEGER NULL, details TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL, phone TEXT NULL, email TEXT NULL, notes TEXT NULL, deleted_at TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT NOT NULL, description TEXT NULL, deleted_at TEXT NULL)');
        $this->db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, category_id INTEGER NOT NULL, name TEXT NOT NULL, unit_price REAL NOT NULL, stock_qty INTEGER NOT NULL DEFAULT 0, is_available INTEGER NOT NULL DEFAULT 1, deleted_at TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $this->db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE order_lines (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL)');
        $this->db->exec("INSERT INTO users (id, full_name, email, role, is_active) VALUES (1, 'Admin Test', 'admin@example.local', 'admin', 1)");
        $this->db->exec("INSERT INTO customers (id, full_name) VALUES (1, 'Customer Test'), (2, 'Deleted Customer')");
        $this->db->exec("UPDATE customers SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2");
        $this->db->exec("INSERT INTO categories (id, name) VALUES (1, 'Active Category'), (2, 'Deleted Category')");
        $this->db->exec("UPDATE categories SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2");
        $this->db->exec("INSERT INTO products (id, category_id, name, unit_price) VALUES (1, 1, 'Active Product', 100), (2, 2, 'Deleted Product', 200)");
        $this->db->exec("UPDATE products SET deleted_at = CURRENT_TIMESTAMP WHERE id = 2");
    }

    protected function tearDown(): void
    {
        unset($this->db);
        if (is_dir($this->sessionPath)) {
            $files = glob($this->sessionPath . DIRECTORY_SEPARATOR . '*');
            if ($files !== false) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }
            rmdir($this->sessionPath);
        }
    }

    public function testSoftAndPermanentDeletionsAreLoggedWithTheirActorAndEntity(): void
    {
        $productController = new ProductController($this->app(), $this->db, $this->csrf);
        $productController->delete(1);

        $categoryController = new CategoryController($this->app(), $this->db, $this->csrf);
        $categoryController->delete(1);

        $customerController = new CustomerController($this->app(), $this->db, $this->csrf);
        $customerController->delete(1);

        $customerController = new CustomerController($this->app(), $this->db, $this->csrf);
        $customerController->permanentlyDelete(2);

        $productController = new ProductController($this->app(), $this->db, $this->csrf);
        $productController->permanentlyDelete(2);

        $categoryController = new CategoryController($this->app(), $this->db, $this->csrf);
        $categoryController->permanentlyDelete(2);

        $events = $this->db->fetchAll(
            'SELECT user_id, action, entity_type, entity_id FROM audit_logs ORDER BY id'
        );
        self::assertCount(6, $events);
        $expected = [
            ['SOFT_DELETE', 'product', 1],
            ['SOFT_DELETE', 'category', 1],
            ['SOFT_DELETE', 'customer', 1],
            ['PERMANENT_DELETE', 'customer', 2],
            ['PERMANENT_DELETE', 'product', 2],
            ['PERMANENT_DELETE', 'category', 2],
        ];
        foreach ($expected as $index => $event) {
            $row = $events[$index] instanceof Collection
                ? $events[$index]->getData()
                : $events[$index];
            self::assertSame(1, (int) $row['user_id']);
            self::assertSame($event[0], $row['action']);
            self::assertSame($event[1], $row['entity_type']);
            self::assertSame($event[2], (int) $row['entity_id']);
        }
    }

    public function testDeletionRollsBackWhenItsAuditEventCannotBeWritten(): void
    {
        $this->db->exec('DROP TABLE audit_logs');
        $controller = new CustomerController($this->app(false), $this->db, $this->csrf);

        try {
            $controller->delete(1);
            self::fail('A failed audit insert must abort the deletion.');
        } catch (PDOException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }

        self::assertNull($this->db->fetchField('SELECT deleted_at FROM customers WHERE id = 1'));
    }

    private function app(bool $redirectExpected = true): Engine
    {
        $request = new Request([
            'url' => '/test',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection(['csrf_token' => $this->csrfToken]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => false,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('get')->with('auth.user')->willReturn(['id' => 1, 'role' => 'admin']);
        $app->method('request')->willReturn($request);
        $app->expects($redirectExpected ? self::once() : self::never())->method('redirect');
        return $app;
    }
}
