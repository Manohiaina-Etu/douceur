<?php

declare(strict_types=1);

namespace Tests\Unit;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use PHPUnit\Framework\TestCase;

class DashboardAlertsTemplateTest extends TestCase
{
    public function testDashboardShowsTextAndFilteredLinksForBothAlerts(): void
    {
        $html = $this->twig()->render('dashboard/index.twig', [
            'scopeLabel' => 'Toutes les commandes',
            'start' => '2026-12-01',
            'end' => '2026-12-14',
            'period' => '30d',
            'todayOrders' => 3,
            'metrics' => ['revenue' => 12000, 'pending_count' => 1, 'order_count' => 3],
            'lowStockCount' => 2,
            'overdueOrderCount' => 1,
            'evolution' => [],
        ]);

        self::assertStringContainsString('Stock bas', $html);
        self::assertStringContainsString('2 produit(s) ont un stock de 5 unités ou moins.', $html);
        self::assertStringContainsString('href="http://localhost/products?stock=low"', $html);
        self::assertStringContainsString('Commandes en retard', $html);
        self::assertStringContainsString('href="http://localhost/orders?overdue=1"', $html);
    }

    public function testProductAndOrderListsDisplayTheActiveAlertFilters(): void
    {
        $twig = $this->twig();
        $productsHtml = $twig->render('products/index.twig', [
            'role' => 'user',
            'success' => null,
            'filterErrors' => [],
            'search' => '',
            'categoryId' => '',
            'availability' => '',
            'stockFilter' => 'low',
            'sort' => 'name',
            'direction' => 'asc',
            'sortQueries' => [
                'name' => '',
                'category' => '',
                'unit_price' => '',
                'stock_qty' => '',
                'is_available' => '',
            ],
            'hasFilters' => true,
            'categories' => [],
            'products' => [],
        ]);
        $ordersHtml = $twig->render('orders/index.twig', [
            'role' => 'user',
            'success' => null,
            'overdueOnly' => true,
            'orders' => [],
        ]);

        self::assertStringContainsString('Stock bas (5 ou moins)', $productsHtml);
        self::assertStringContainsString('value="low" selected', $productsHtml);
        self::assertStringContainsString('dont l’heure de retrait est dépassée', $ordersHtml);
        self::assertStringContainsString('href="http://localhost/orders">Voir toutes les commandes</a>', $ordersHtml);
        self::assertStringContainsString('<h2>Aucune commande en retard</h2>', $ordersHtml);
    }

    private function twig(): Environment
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $twig->addGlobal('base_url', 'http://localhost/');
        $twig->addGlobal('csp_nonce', 'test-nonce');
        $twig->addGlobal('auth_user', null);
        $twig->addGlobal('csrf_token', 'test-csrf-token');

        return $twig;
    }
}
