<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

/** Read-only aggregate queries for the sales dashboard. */
class Dashboard
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return array<string,int|float> */
    public function metrics(string $start, string $end, int $userId, bool $manager): array
    {
        $scope = $manager ? '' : ' AND user_id = ?';
        $params = [$start . ' 00:00:00', $end . ' 23:59:59'];
        if (!$manager) {
            $params[] = $userId;
        }
        $row = $this->db->fetchRow(
            "SELECT COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status <> 'annulee' THEN total_amount ELSE 0 END), 0) AS revenue,
                    SUM(CASE WHEN status = 'en_attente' THEN 1 ELSE 0 END) AS pending_count
             FROM orders
             WHERE created_at >= ? AND created_at <= ?{$scope}",
            $params
        );
        $data = $row === null ? [] : $row->getData();
        return [
            'order_count' => (int) ($data['order_count'] ?? 0),
            'revenue' => (float) ($data['revenue'] ?? 0),
            'pending_count' => (int) ($data['pending_count'] ?? 0),
        ];
    }

    /** @return array<int,array{day:string,order_count:int,revenue:float}> */
    public function evolution(string $start, string $end, int $userId, bool $manager): array
    {
        $scope = $manager ? '' : ' AND user_id = ?';
        $params = [$start . ' 00:00:00', $end . ' 23:59:59'];
        if (!$manager) {
            $params[] = $userId;
        }
        $rows = $this->db->fetchAll(
            "SELECT DATE(created_at) AS day,
                    COUNT(*) AS order_count,
                    COALESCE(SUM(CASE WHEN status <> 'annulee' THEN total_amount ELSE 0 END), 0) AS revenue
             FROM orders
             WHERE created_at >= ? AND created_at <= ?{$scope}
             GROUP BY DATE(created_at)
             ORDER BY DATE(created_at) ASC",
            $params
        );
        $result = [];
        foreach ($rows as $row) {
            $data = is_object($row) && method_exists($row, 'getData') ? $row->getData() : (array) $row;
            $result[] = [
                'day' => (string) ($data['day'] ?? ''),
                'order_count' => (int) ($data['order_count'] ?? 0),
                'revenue' => (float) ($data['revenue'] ?? 0),
            ];
        }
        return $result;
    }

    public function todayOrders(int $userId, bool $manager, string $today): int
    {
        $sql = 'SELECT COUNT(*) AS total FROM orders WHERE DATE(created_at) = ?';
        $params = [$today];
        if (!$manager) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $row = $this->db->fetchRow($sql, $params);
        $data = $row === null ? [] : $row->getData();
        return (int) ($data['total'] ?? 0);
    }

    public function lowStockCount(int $threshold): int
    {
        $row = $this->db->fetchRow(
            'SELECT COUNT(*) AS total
             FROM products
             WHERE deleted_at IS NULL AND stock_qty <= ?',
            [$threshold]
        );
        $data = $row === null ? [] : $row->getData();
        return (int) ($data['total'] ?? 0);
    }

    public function overdueOrderCount(string $now, int $userId, bool $manager): int
    {
        $sql = "SELECT COUNT(*) AS total
                FROM orders
                WHERE pickup_date < ?
                  AND status NOT IN ('livree', 'annulee', 'draft')";
        $params = [$now];
        if (!$manager) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }

        $row = $this->db->fetchRow($sql, $params);
        $data = $row === null ? [] : $row->getData();
        return (int) ($data['total'] ?? 0);
    }
}
