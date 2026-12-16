<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/**
 * Email verification and pending-email change workflow.
 */
class EmailVerificationService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Create a new verification link for registration or email change.
     *
     * @return array{status:'created',token:string,email:string}|array{status:'invalid'|'not_found'|'already_verified'|'no_pending_email'|'limited'}
     */
    public function issueForUser(int $userId, string $purpose, int $validMinutes = 60): array
    {
        if (!in_array($purpose, ['registration', 'email_change'], true)) {
            return ['status' => 'invalid'];
        }

        $row = $this->db->fetchRow(
            'SELECT email, pending_email, email_verified_at FROM users WHERE id = ? AND is_active = 1',
            [$userId]
        );
        if ($row === null) {
            return ['status' => 'not_found'];
        }

        $user = $row->getData();
        if ($purpose === 'registration') {
            if ($user['email_verified_at'] !== null) {
                return ['status' => 'already_verified'];
            }
            $targetEmail = (string) $user['email'];
        } else {
            $targetEmail = (string) ($user['pending_email'] ?? '');
            if ($targetEmail === '') {
                return ['status' => 'no_pending_email'];
            }
        }

        $now = new \DateTimeImmutable('now');
        $cutoff = $now->modify('-15 minutes')->format('Y-m-d H:i:s');
        $countRow = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM email_verification_tokens
             WHERE user_id = ? AND purpose = ? AND created_at >= ?',
            [$userId, $purpose, $cutoff]
        );
        if ($countRow === null) {
            throw new \RuntimeException('Unable to count recent email verification requests.');
        }
        if ((int) $countRow->getData()['total'] >= 3) {
            return ['status' => 'limited'];
        }

        $this->db->runQuery(
            'UPDATE email_verification_tokens SET used_at = ?
             WHERE user_id = ? AND purpose = ? AND used_at IS NULL',
            [$now->format('Y-m-d H:i:s'), $userId, $purpose]
        );

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->db->runQuery(
            'INSERT INTO email_verification_tokens
                (user_id, email, token_hash, purpose, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $targetEmail,
                hash('sha256', $token),
                $purpose,
                $now->modify('+' . $validMinutes . ' minutes')->format('Y-m-d H:i:s'),
                $now->format('Y-m-d H:i:s'),
            ]
        );

        return ['status' => 'created', 'token' => $token, 'email' => $targetEmail];
    }

    /**
     * Set a pending email without replacing the currently verified address.
     *
     * @return string pending, unchanged, email_exists, or not_found
     */
    public function requestEmailChange(int $userId, string $newEmail): string
    {
        $userRow = $this->db->fetchRow(
            'SELECT email FROM users WHERE id = ? AND is_active = 1',
            [$userId]
        );
        if ($userRow === null) {
            return 'not_found';
        }

        $currentEmail = strtolower((string) $userRow->getData()['email']);
        $newEmail = strtolower(trim($newEmail));
        if ($newEmail === $currentEmail) {
            return 'unchanged';
        }

        $existing = $this->db->fetchRow(
            'SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?',
            [$newEmail, $userId]
        );
        if ($existing !== null) {
            return 'email_exists';
        }

        $this->db->runQuery(
            'UPDATE users SET pending_email = ? WHERE id = ? AND is_active = 1',
            [$newEmail, $userId]
        );

        return 'pending';
    }

    public function verify(string $token): string
    {
        if ($token === '' || strlen($token) > 128) {
            return 'invalid';
        }

        $tokenHash = hash('sha256', $token);
        $now = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $this->db->beginTransaction();
        try {
            $row = $this->db->fetchRow(
                'SELECT id, user_id, email, purpose
                 FROM email_verification_tokens
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
                [$tokenHash, $now]
            );
            if ($row === null) {
                $this->db->rollBack();
                return 'invalid';
            }

            $data = $row->getData();
            $claim = $this->db->prepare(
                'UPDATE email_verification_tokens SET used_at = ?
                 WHERE id = ? AND used_at IS NULL AND expires_at > ?'
            );
            $claim->execute([$now, (int) $data['id'], $now]);
            if ($claim->rowCount() !== 1) {
                $this->db->rollBack();
                return 'invalid';
            }

            $userId = (int) $data['user_id'];
            if ($data['purpose'] === 'registration') {
                $update = $this->db->prepare(
                    'UPDATE users SET email_verified_at = ? WHERE id = ? AND LOWER(email) = LOWER(?) AND is_active = 1'
                );
                $update->execute([$now, $userId, (string) $data['email']]);
            } elseif ($data['purpose'] === 'email_change') {
                $conflict = $this->db->fetchRow(
                    'SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?',
                    [(string) $data['email'], $userId]
                );
                if ($conflict !== null) {
                    $this->db->rollBack();
                    return 'email_exists';
                }
                $update = $this->db->prepare(
                    'UPDATE users SET email = ?, pending_email = NULL, email_verified_at = ?
                     WHERE id = ? AND LOWER(pending_email) = LOWER(?) AND is_active = 1'
                );
                $update->execute([(string) $data['email'], $now, $userId, (string) $data['email']]);
            } else {
                $this->db->rollBack();
                return 'invalid';
            }

            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'invalid';
            }

            $this->db->runQuery(
                'UPDATE email_verification_tokens SET used_at = ?
                 WHERE user_id = ? AND purpose = ? AND used_at IS NULL',
                [$now, $userId, (string) $data['purpose']]
            );
            $this->db->commit();
            return 'verified';
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array{email:string,email_verified_at:?string,pending_email:?string}|null
     */
    public function status(int $userId): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT email, email_verified_at, pending_email FROM users WHERE id = ?',
            [$userId]
        );
        if ($row === null) {
            return null;
        }
        $data = $row->getData();
        return [
            'email' => (string) $data['email'],
            'email_verified_at' => $data['email_verified_at'] !== null ? (string) $data['email_verified_at'] : null,
            'pending_email' => $data['pending_email'] !== null ? (string) $data['pending_email'] : null,
        ];
    }

    /**
     * Find an unverified user by email for a generic resend endpoint.
     *
     * @return int|null
     */
    public function unverifiedUserId(string $email): ?int
    {
        $row = $this->db->fetchRow(
            'SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND email_verified_at IS NULL AND is_active = 1',
            [$email]
        );
        return $row === null ? null : (int) $row->getData()['id'];
    }
}
