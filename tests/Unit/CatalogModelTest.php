<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Category;
use App\Model\Product;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class CatalogModelTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var Category */
    private $categories;

    /** @var Product */
    private $products;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_catalog_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $this->db = DatabaseFactory::create($config);
        $this->db->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                description TEXT,
                deleted_at TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                unit_price REAL NOT NULL CHECK (unit_price >= 0),
                stock_qty INTEGER NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
                is_available INTEGER NOT NULL DEFAULT 1 CHECK (is_available IN (0, 1)),
                deleted_at TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
            )'
        );
        $this->db->exec(
            'CREATE TABLE order_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL
            )'
        );
        $this->categories = new Category($this->db);
        $this->products = new Product($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->products, $this->categories, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testCategoriesAndProductsRetainTheirRelationshipAndHideSoftDeletedProducts(): void
    {
        $category = $this->categories->createCategory([
            'name' => 'Viennoiseries',
            'description' => 'Produits du matin',
        ]);
        $categoryId = (int) $category['id'];
        $secondCategory = $this->categories->createCategory([
            'name' => 'Pâtisseries',
            'description' => null,
        ]);
        self::assertCount(2, $this->categories->all());
        $foundCategory = $this->categories->findById($categoryId);
        self::assertNotNull($foundCategory);
        self::assertSame('Viennoiseries', $foundCategory['name']);

        $product = $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Croissant',
            'unit_price' => 2500.0,
            'stock_qty' => 10,
            'is_available' => 1,
        ]);
        $productId = (int) $product['id'];

        $listed = $this->products->allActiveWithCategories();
        self::assertCount(1, $listed);
        self::assertSame('Viennoiseries', $listed[0]['category_name']);
        $categoryCounts = array_column($this->categories->allWithProductCounts(), 'product_count', 'name');
        self::assertSame(1, (int) $categoryCounts['Viennoiseries']);

        $updated = $this->products->updateActiveById($productId, [
            'category_id' => (int) $secondCategory['id'],
            'name' => 'Croissant pur beurre',
            'unit_price' => 2700.0,
            'stock_qty' => 8,
            'is_available' => 0,
        ]);
        self::assertNotNull($updated);
        self::assertSame('Pâtisseries', $updated['category_name']);
        self::assertSame(2700.0, (float) $updated['unit_price']);

        $this->db->runQuery('UPDATE products SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?', [$productId]);
        self::assertSame([], $this->products->allActiveWithCategories());
        self::assertNull($this->products->findActiveById($productId));
        $categoryCounts = array_column($this->categories->allWithProductCounts(), 'product_count', 'name');
        self::assertSame(0, (int) $categoryCounts['Pâtisseries']);
    }

    public function testProductSearchFiltersAndSortingAreAppliedByTheDatabase(): void
    {
        $viennoiseries = $this->categories->createCategory([
            'name' => 'Viennoiseries',
            'description' => null,
        ]);
        $patisseries = $this->categories->createCategory([
            'name' => 'Pâtisseries',
            'description' => null,
        ]);
        $this->products->createProduct([
            'category_id' => (int) $viennoiseries['id'],
            'name' => 'Croissant',
            'unit_price' => 2500.0,
            'stock_qty' => 4,
            'is_available' => 1,
        ]);
        $this->products->createProduct([
            'category_id' => (int) $viennoiseries['id'],
            'name' => 'Pain au chocolat',
            'unit_price' => 3000.0,
            'stock_qty' => 0,
            'is_available' => 0,
        ]);
        $this->products->createProduct([
            'category_id' => (int) $patisseries['id'],
            'name' => 'Tarte',
            'unit_price' => 9000.0,
            'stock_qty' => 2,
            'is_available' => 1,
        ]);

        $searchResults = $this->products->allActiveWithCategories('Viennoiseries', null, 1, 'unit_price', 'desc');
        self::assertCount(1, $searchResults);
        self::assertSame('Croissant', $searchResults[0]['name']);

        $categoryResults = $this->products->allActiveWithCategories(
            null,
            (int) $viennoiseries['id'],
            null,
            'name',
            'desc'
        );
        self::assertSame(['Pain au chocolat', 'Croissant'], array_column($categoryResults, 'name'));

        $invalidSortResults = $this->products->allActiveWithCategories(null, null, null, 'name; DROP TABLE products', 'desc');
        self::assertSame(['Tarte', 'Pain au chocolat', 'Croissant'], array_column($invalidSortResults, 'name'));
    }

    public function testLowStockFilterUsesSharedThresholdAndOnlyListsActiveProducts(): void
    {
        $category = $this->categories->createCategory([
            'name' => 'Stocks faibles',
            'description' => null,
        ]);
        $categoryId = (int) $category['id'];
        $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Croissant',
            'unit_price' => 2500.0,
            'stock_qty' => Product::LOW_STOCK_THRESHOLD,
            'is_available' => 0,
        ]);
        $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Éclair',
            'unit_price' => 4500.0,
            'stock_qty' => 0,
            'is_available' => 1,
        ]);
        $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Tarte',
            'unit_price' => 5500.0,
            'stock_qty' => Product::LOW_STOCK_THRESHOLD + 1,
            'is_available' => 1,
        ]);

        $this->db->runQuery(
            'INSERT INTO products (category_id,name,unit_price,stock_qty,is_available,deleted_at)
             VALUES (?,?,?,?,?,?)',
            [$categoryId, 'Produit archivé', 1000, 1, 1, '2026-12-14 00:00:00']
        );

        $lowStock = $this->products->allActiveWithCategories(null, null, null, 'name', 'asc', true);
        self::assertSame(['Croissant', 'Éclair'], array_column($lowStock, 'name'));
    }

    public function testProductAndCategoryDeletionPreservesLinkedRows(): void
    {
        $category = $this->categories->createCategory([
            'name' => 'Archive tests',
            'description' => null,
        ]);
        $categoryId = (int) $category['id'];
        $product = $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Archived croissant',
            'unit_price' => 1000.0,
            'stock_qty' => 2,
            'is_available' => 1,
        ]);
        $productId = (int) $product['id'];

        self::assertSame('has_active_products', $this->categories->softDeleteActiveById($categoryId));
        self::assertTrue($this->products->softDeleteActiveById($productId));
        self::assertNull($this->products->findActiveById($productId));
        self::assertCount(1, $this->products->findDeletedWithCategories());
        self::assertSame('deleted', $this->categories->softDeleteActiveById($categoryId));
        self::assertSame([], $this->categories->all());
        self::assertCount(1, $this->categories->deletedWithProductCounts());
        self::assertSame('category_deleted', $this->products->restoreDeletedById($productId));
        self::assertSame('has_products', $this->categories->permanentlyDeleteDeletedById($categoryId));

        self::assertTrue($this->categories->restoreDeletedById($categoryId));
        self::assertSame('restored', $this->products->restoreDeletedById($productId));
        self::assertTrue($this->products->softDeleteActiveById($productId));
        self::assertSame('deleted', $this->categories->softDeleteActiveById($categoryId));

        $this->db->runQuery('INSERT INTO order_lines (product_id) VALUES (?)', [$productId]);
        self::assertSame('has_order_lines', $this->products->permanentlyDeleteDeletedById($productId));
        self::assertSame('has_products', $this->categories->permanentlyDeleteDeletedById($categoryId));
    }

    public function testUnreferencedArchivedProductAndCategoryCanBePermanentlyDeleted(): void
    {
        $category = $this->categories->createCategory([
            'name' => 'Disposable category',
            'description' => null,
        ]);
        $categoryId = (int) $category['id'];
        $product = $this->products->createProduct([
            'category_id' => $categoryId,
            'name' => 'Disposable product',
            'unit_price' => 1000.0,
            'stock_qty' => 1,
            'is_available' => 1,
        ]);
        $productId = (int) $product['id'];

        self::assertTrue($this->products->softDeleteActiveById($productId));
        self::assertSame('deleted', $this->categories->softDeleteActiveById($categoryId));
        self::assertSame('deleted', $this->products->permanentlyDeleteDeletedById($productId));
        self::assertSame('deleted', $this->categories->permanentlyDeleteDeletedById($categoryId));
        self::assertNull($this->products->findDeletedById($productId));
        self::assertNull($this->categories->findDeletedById($categoryId));
    }
}
