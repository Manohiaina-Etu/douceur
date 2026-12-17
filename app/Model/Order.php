<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;
use InvalidArgumentException;

/** Persistence operations for orders and their immutable unit-price snapshots. */
class Order
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return array<int,array<string,mixed>> */
    public function allForUser(int $userId, bool $manager, ?string $pickupBefore = null): array
    {
        $sql = 'SELECT o.*, c.full_name AS customer_name, u.full_name AS author_name
                FROM orders o INNER JOIN customers c ON c.id = o.customer_id
                INNER JOIN users u ON u.id = o.user_id';
        $params = [];
        $conditions = [];
        if (!$manager) {
            $conditions[] = 'o.user_id = ?';
            $params[] = $userId;
        }
        if ($pickupBefore !== null) {
            $conditions[] = "o.pickup_date < ? AND o.status NOT IN ('livree', 'annulee', 'draft')";
            $params[] = $pickupBefore;
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY o.created_at DESC, o.id DESC';
        return $this->normalizeRows($this->db->fetchAll($sql, $params));
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $id, int $userId, bool $manager): ?array
    {
        $sql = 'SELECT o.*, c.full_name AS customer_name, c.phone AS customer_phone, u.full_name AS author_name
                FROM orders o INNER JOIN customers c ON c.id = o.customer_id
                INNER JOIN users u ON u.id = o.user_id WHERE o.id = ?';
        $params = [$id];
        if (!$manager) {
            $sql .= ' AND o.user_id = ?';
            $params[] = $userId;
        }
        $row = $this->db->fetchRow($sql, $params);
        if ($row === null) {
            return null;
        }
        $order = $row->getData();
        $order['lines'] = $this->db->fetchAll(
            'SELECT ol.*, p.name AS product_name FROM order_lines ol INNER JOIN products p ON p.id = ol.product_id WHERE ol.order_id = ? ORDER BY ol.id',
            [$id]
        );
        return $order;
    }

    /** @return array<int,array<string,mixed>> */
    public function customers(): array
    {
        return $this->normalizeRows($this->db->fetchAll('SELECT id, full_name, phone FROM customers WHERE deleted_at IS NULL ORDER BY full_name'));
    }

    /** @return array<int,array<string,mixed>> */
    public function products(): array
    {
        return $this->normalizeRows($this->db->fetchAll('SELECT id, name, unit_price, stock_qty FROM products WHERE deleted_at IS NULL AND is_available = 1 ORDER BY name'));
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    public function valider(array $data, bool $strictIntegerTypes = false): array
    {
        $errors = [];
        $customerId = $this->integerValue($data['customer_id'] ?? null, $strictIntegerTypes);
        $customerIds = array_map('intval', array_column($this->customers(), 'id'));
        if (!is_int($customerId) || $customerId < 1 || !in_array($customerId, $customerIds, true)) {
            $errors['customer_id'] = 'Sélectionnez un client valide.';
        }

        $orderType = $data['order_type'] ?? null;
        if (!is_string($orderType) || !in_array($orderType, ['boutique', 'commande_speciale'], true)) {
            $errors['order_type'] = 'Type de commande invalide.';
        }

        $pickupDate = $data['pickup_date'] ?? null;
        $date = is_string($pickupDate)
            ? \DateTime::createFromFormat('!Y-m-d\TH:i', $pickupDate)
            : false;
        if ($date === false || $date->format('Y-m-d\TH:i') !== $pickupDate) {
            $errors['pickup_date'] = 'Indiquez une date et une heure de retrait valides.';
        }

        $notes = $data['notes'] ?? null;
        if ($notes !== null && !is_string($notes)) {
            $errors['notes'] = 'Les notes doivent être du texte.';
        }

        $lines = $data['lines'] ?? null;
        if (!is_array($lines) || count($lines) < 1 || count($lines) > 30 || array_values($lines) !== $lines) {
            $errors['lines'] = 'Ajoutez entre 1 et 30 lignes de produits.';
        } else {
            $productIds = array_map('intval', array_column($this->products(), 'id'));
            foreach ($lines as $index => $line) {
                if (!is_array($line)) {
                    $errors['product_id_' . $index] = 'Sélectionnez un produit valide.';
                    $errors['quantity_' . $index] = 'Saisissez une quantité entière de 1 à 10 000.';
                    continue;
                }

                $productId = $this->integerValue($line['product_id'] ?? null, $strictIntegerTypes);
                if (!is_int($productId) || $productId < 1 || !in_array($productId, $productIds, true)) {
                    $errors['product_id_' . $index] = 'Sélectionnez un produit valide.';
                }

                $quantity = $this->integerValue($line['quantity'] ?? null, $strictIntegerTypes);
                if (!is_int($quantity) || $quantity < 1 || $quantity > 10000) {
                    $errors['quantity_' . $index] = 'Saisissez une quantité entière de 1 à 10 000.';
                }
            }
        }

        return $errors;
    }

    /**
     * @param mixed $value
     * @return int|false
     */
    private function integerValue($value, bool $strictIntegerTypes)
    {
        if (is_int($value)) {
            return $value;
        }
        if ($strictIntegerTypes || !is_string($value)) {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_INT);
    }

    /** @param array<int,array{product_id:int,quantity:int}> $lines */
    public function create(int $customerId, int $userId, string $type, string $pickupDate, ?string $notes, array $lines): int
    {
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare('INSERT INTO orders (customer_id,user_id,order_type,status,pickup_date,total_amount,notes) VALUES (?,?,?,?,?,0,?)');
            $statement->execute([$customerId, $userId, $type, 'draft', $pickupDate, $notes]);
            $orderId = (int) $this->db->lastInsertId();
            $this->replaceLines($orderId, $lines);
            $this->recalculate($orderId);
            $this->db->commit();
            return $orderId;
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /** @param array<int,array{product_id:int,quantity:int}> $lines */
    public function updateDraft(int $id, int $userId, bool $manager, int $customerId, string $type, string $pickupDate, ?string $notes, array $lines): bool
    {
        $this->db->beginTransaction();
        try {
            $sql = "UPDATE orders SET customer_id=?, order_type=?, pickup_date=?, notes=? WHERE id=? AND status='draft'";
            $params = [$customerId, $type, $pickupDate, $notes, $id];
            if (!$manager) {
                $sql .= ' AND user_id=?';
                $params[] = $userId;
            }
            $statement = $this->db->prepare($sql);
            $statement->execute($params);
            if ($statement->rowCount() < 1) {
                $exists = $this->db->fetchRow("SELECT id FROM orders WHERE id=? AND status='draft'" . ($manager ? '' : ' AND user_id=?'), $manager ? [$id] : [$id, $userId]);
                if ($exists === null) {
                    $this->db->rollBack();
                    return false;
                }
            }
            $this->replaceLines($id, $lines);
            $this->recalculate($id);
            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /** @param array<int,array{product_id:int,quantity:int}> $lines */
    private function replaceLines(int $orderId, array $lines): void
    {
        $this->db->prepare('DELETE FROM order_lines WHERE order_id=?')->execute([$orderId]);
        $insert = $this->db->prepare('INSERT INTO order_lines (order_id,product_id,quantity,unit_price) SELECT ?, id, ?, unit_price FROM products WHERE id=? AND deleted_at IS NULL AND is_available=1');
        foreach ($lines as $line) {
            $insert->execute([$orderId, $line['quantity'], $line['product_id']]);
            if ($insert->rowCount() !== 1) {
                throw new InvalidArgumentException('Produit invalide ou indisponible');
            }
        }
    }

    private function recalculate(int $orderId): void
    {
        $this->db->prepare('UPDATE orders SET total_amount = COALESCE((SELECT SUM(quantity * unit_price) FROM order_lines WHERE order_id=?),0) WHERE id=?')->execute([$orderId, $orderId]);
    }

    public function changeStatus(int $id, int $userId, bool $manager, string $status): bool
    {
        $allowed = $manager
            ? ['en_attente' => ['en_preparation', 'annulee'], 'en_preparation' => ['prete', 'annulee'], 'prete' => ['livree', 'annulee'], 'draft' => ['en_attente', 'annulee']]
            : ['draft' => ['annulee']];
        $row = $this->db->fetchRow('SELECT status FROM orders WHERE id=?' . ($manager ? '' : ' AND user_id=?'), $manager ? [$id] : [$id, $userId]);
        if ($row === null) {
            return false;
        }
        $current = (string) $row->getData()['status'];
        if (!isset($allowed[$current]) || !in_array($status, $allowed[$current], true)) {
            return false;
        }
        $statement = $this->db->prepare('UPDATE orders SET status=? WHERE id=? AND status=?');
        $statement->execute([$status, $id, $current]);
        return $statement->rowCount() === 1;
    }

    /**
     * @param array<int, mixed> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRows(array $rows): array
    {
        /** @var array<int,array<string,mixed>> $normalized */
        $normalized = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $normalized[] = $row;
            } elseif (is_object($row) && method_exists($row, 'getData')) {
                $data = $row->getData();
                if (is_array($data)) {
                    /** @var array<string,mixed> $data */
                    $normalized[] = $data;
                }
            }
        }
        return $normalized;
    }

}
