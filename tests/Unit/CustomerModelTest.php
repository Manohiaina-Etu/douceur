<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Customer;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class CustomerModelTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var Customer */
    private $customers;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_customers_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $this->db = DatabaseFactory::create($config);
        $this->db->exec(
            'CREATE TABLE customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                notes TEXT,
                deleted_at TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec(
            'CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
            )'
        );
        $this->customers = new Customer($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->customers, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testCreateFindUpdateAndSoftDeleteCustomer(): void
    {
        $created = $this->customers->createCustomer([
            'full_name' => 'Miora Test',
            'phone' => '034 12 345 67',
            'email' => 'miora@example.local',
            'notes' => 'Client fidèle',
        ]);
        $id = (int) $created['id'];

        $found = $this->customers->findActiveById($id);
        self::assertNotNull($found);
        self::assertSame('Miora Test', $found['full_name']);
        self::assertNotNull($this->customers->updateActiveById($id, [
            'full_name' => 'Miora Rakoto',
            'phone' => null,
            'email' => 'miora@example.local',
            'notes' => 'Préférence mise à jour',
        ]));
        $updated = $this->customers->findActiveById($id);
        self::assertNotNull($updated);
        self::assertSame('Miora Rakoto', $updated['full_name']);

        self::assertTrue($this->customers->softDeleteActiveById($id));
        self::assertNull($this->customers->findActiveById($id));
        self::assertFalse($this->customers->softDeleteActiveById($id));
        self::assertSame(0, $this->customers->countActive());
    }

    public function testActiveCustomerPaginationUsesStableOrderAndExcludesDeletedRows(): void
    {
        foreach (['Zoé', 'Alice', 'Mina', 'Lova', 'Tiana', 'Fara', 'Noro', 'Solo', 'Kanto', 'Hanta', 'Bako'] as $name) {
            $this->customers->createCustomer([
                'full_name' => $name,
                'phone' => null,
                'email' => null,
                'notes' => null,
            ]);
        }
        $this->customers->softDeleteActiveById(1);

        self::assertSame(10, $this->customers->countActive());
        $firstPage = $this->customers->findActivePage(1, 5);
        $secondPage = $this->customers->findActivePage(2, 5);
        self::assertCount(5, $firstPage);
        self::assertCount(5, $secondPage);
        self::assertSame([2, 3, 4, 5, 6], array_column($firstPage, 'id'));
        self::assertSame([7, 8, 9, 10, 11], array_column($secondPage, 'id'));
    }

    public function testDeletedCustomerCanBeRestoredOrPurgedOnlyWhenUnreferenced(): void
    {
        $created = $this->customers->createCustomer([
            'full_name' => 'Archived Customer',
            'phone' => null,
            'email' => null,
            'notes' => null,
        ]);
        $customerId = (int) $created['id'];
        self::assertTrue($this->customers->softDeleteActiveById($customerId));
        self::assertSame(1, $this->customers->countDeleted());
        self::assertTrue($this->customers->restoreDeletedById($customerId));
        self::assertNotNull($this->customers->findActiveById($customerId));

        self::assertTrue($this->customers->softDeleteActiveById($customerId));
        $this->db->runQuery('INSERT INTO orders (customer_id) VALUES (?)', [$customerId]);
        self::assertSame('in_use', $this->customers->permanentlyDeleteDeletedById($customerId));
        self::assertNotNull($this->customers->findDeletedById($customerId));
    }

    public function testUnreferencedDeletedCustomerCanBePermanentlyDeleted(): void
    {
        $created = $this->customers->createCustomer([
            'full_name' => 'Disposable Customer',
            'phone' => null,
            'email' => null,
            'notes' => null,
        ]);
        $customerId = (int) $created['id'];
        self::assertTrue($this->customers->softDeleteActiveById($customerId));
        self::assertSame('deleted', $this->customers->permanentlyDeleteDeletedById($customerId));
        self::assertNull($this->customers->findDeletedById($customerId));
    }
}
