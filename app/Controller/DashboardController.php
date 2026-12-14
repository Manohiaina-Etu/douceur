<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Dashboard;
use App\Model\Product;
use flight\database\SimplePdo;
use flight\Engine;

class DashboardController
{
    /** @var Engine */
    private $app;
    /** @var Dashboard */
    private $dashboard;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->dashboard = new Dashboard($db);
    }

    public function index(): void
    {
        $user = $this->app->get('auth.user');
        if (!is_array($user)) {
            $this->app->halt(403, 'Accès interdit.', false);
            return;
        }
        $userId = (int) ($user['id'] ?? 0);
        $manager = in_array((string) ($user['role'] ?? ''), ['manager', 'admin'], true);
        $query = $this->app->request()->query->getData();
        $period = isset($query['period']) && is_string($query['period']) ? $query['period'] : '30d';
        $now = new \DateTimeImmutable('now');
        $today = new \DateTimeImmutable('today');
        $end = $today;
        $start = $today->modify('-29 days');
        if ($period === 'today') {
            $start = $today;
        } elseif ($period === '7d') {
            $start = $today->modify('-6 days');
        } elseif ($period === '90d') {
            $start = $today->modify('-89 days');
        } elseif ($period === 'custom') {
            $candidateStart = isset($query['start']) && is_string($query['start']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $query['start']) : false;
            $candidateEnd = isset($query['end']) && is_string($query['end']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $query['end']) : false;
            if ($candidateStart && $candidateEnd && $candidateStart <= $candidateEnd && $candidateEnd <= $today && $candidateStart->diff($candidateEnd)->days <= 365) {
                $start = $candidateStart;
                $end = $candidateEnd;
            } else {
                $period = '30d';
            }
        } else {
            $period = '30d';
        }

        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');
        $metrics = $this->dashboard->metrics($startDate, $endDate, $userId, $manager);
        $evolution = $this->dashboard->evolution($startDate, $endDate, $userId, $manager);
        $maxRevenue = 0.0;
        foreach ($evolution as $point) {
            $maxRevenue = max($maxRevenue, $point['revenue']);
        }
        foreach ($evolution as &$point) {
            $point['bar_height'] = $maxRevenue > 0 ? max(3, (int) round(($point['revenue'] / $maxRevenue) * 100)) : 3;
            $point['label'] = (new \DateTimeImmutable($point['day']))->format('d/m');
        }
        unset($point);

        $this->app->render('dashboard/index', [
            'user' => $user,
            'role' => (string) ($user['role'] ?? 'user'),
            'period' => $period,
            'start' => $startDate,
            'end' => $endDate,
            'metrics' => $metrics,
            'todayOrders' => $this->dashboard->todayOrders($userId, $manager, $today->format('Y-m-d')),
            'lowStockCount' => $this->dashboard->lowStockCount(Product::LOW_STOCK_THRESHOLD),
            'overdueOrderCount' => $this->dashboard->overdueOrderCount(
                $now->format('Y-m-d H:i:s'),
                $userId,
                $manager
            ),
            'evolution' => $evolution,
            'scopeLabel' => $manager ? 'Toutes les commandes' : 'Vos commandes',
        ]);
    }
}
