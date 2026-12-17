<?php

declare(strict_types=1);

namespace App\Model;

use flight\database\SimplePdo;

/**
 * Password reset token persistence and one-time consumption.
 */
class PasswordReset
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{status:'created',token:string}|array{status:'unknown'|'limited'}
     * @return array{status:string,token?:string}
     * status is created, unknown, or limited.
     */
    public function issue(string $email, int $limit = 3, int $windowMinutes = 15, int $validMinutes = 30): array
    {
        $emailHash = hash('sha256', strtolower(trim($email)));
        $now = new \DateTimeImmutable('now');
        $cutoff = $now->modify('-' . $windowMinutes . ' minutes')->format('Y-m-d H:i:s');

        $countRow = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM password_reset_tokens WHERE email_hash = ? AND created_at >= ?',
            [$emailHash, $cutoff]
        );
        $countData = $countRow === null ? [] : $countRow->getData();
        if ((int) ($countData['total'] ?? 0) >= $limit) {
            return ['status' => 'limited'];
        }

        $userRow = $this->db->fetchRow(
            'SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND is_active = 1',
            [$email]
        );
        if ($userRow === null) {
            // Record the attempt too, so unknown addresses are rate-limited identically.
            $this->db->runQuery(
                'INSERT INTO password_reset_tokens (user_id, email_hash, token_hash, expires_at, created_at)
                 VALUES (NULL, ?, ?, ?, ?)',
                [$emailHash, hash('sha256', random_bytes(32)), $now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')]
            );
            return ['status' => 'unknown'];
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (user_id, email_hash, token_hash, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?)',
            [
                (int) $userRow->getData()['id'],
                $emailHash,
                hash('sha256', $token),
                $now->modify('+' . $validMinutes . ' minutes')->format('Y-m-d H:i:s'),
                $now->format('Y-m-d H:i:s'),
            ]
        );

        return ['status' => 'created', 'token' => $token];
    }

    public function isValid(string $token): bool
    {
        if ($token === '' || strlen($token) > 128) {
            return false;
        }
        return $this->db->fetchRow(
            'SELECT id FROM password_reset_tokens
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? AND user_id IS NOT NULL',
            [hash('sha256', $token), (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s')]
        ) !== null;
    }

    public function consume(string $token, string $newPassword): bool
    {
        if ($token === '' || strlen($token) > 128) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $now = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $this->db->beginTransaction();
        try {
            $row = $this->db->fetchRow(
                'SELECT id, user_id FROM password_reset_tokens
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > ? AND user_id IS NOT NULL',
                [$tokenHash, $now]
            );
            if ($row === null) {
                $this->db->rollBack();
                return false;
            }

            $data = $row->getData();
            $tokenId = (int) $data['id'];
            $userId = (int) $data['user_id'];

            $claim = $this->db->prepare(
                'UPDATE password_reset_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL AND expires_at > ?'
            );
            $claim->execute([$now, $tokenId, $now]);
            if ($claim->rowCount() !== 1) {
                $this->db->rollBack();
                return false;
            }

            $passwordUpdate = $this->db->prepare(
                'UPDATE users SET password_hash = ? WHERE id = ? AND is_active = 1'
            );
            $passwordUpdate->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
            if ($passwordUpdate->rowCount() !== 1) {
                $this->db->rollBack();
                return false;
            }
            // Invalidate any other outstanding reset links for this account.
            $this->db->runQuery(
                'UPDATE password_reset_tokens SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
                [$now, $userId]
            );
            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }
}
