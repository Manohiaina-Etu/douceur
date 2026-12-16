<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use flight\Session;

final class AuthService
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    public function __construct(SimplePdo $db, Session $session)
    {
        $this->db = $db;
        $this->session = $session;
    }

    public function register(string $fullName, string $email, string $password): bool
    {
        $existingUser = $this->db->fetchRow(
            'SELECT id FROM users WHERE email = ?',
            [$email]
        );

        if ($existingUser !== null) {
            return false;
        }

        $statement = $this->db->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, is_active)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $fullName,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
            'user',
            1,
        ]);

        return true;
    }

    public function authenticate(string $email, string $password): bool
    {
        $row = $this->db->fetchRow(
            'SELECT id, password_hash, role, is_active, email_verified_at FROM users WHERE email = ?',
            [$email]
        );

        if ($row === null) {
            return false;
        }

        $user = $row->getData();
        $passwordHash = $user['password_hash'] ?? null;
        if ((int) ($user['is_active'] ?? 0) !== 1
            || ($user['email_verified_at'] ?? null) === null
            || !in_array($user['role'] ?? null, ['user', 'manager', 'admin'], true)
            || !is_string($passwordHash)
            || !password_verify($password, $passwordHash)
        ) {
            return false;
        }

        $this->session->regenerate(true);
        $this->session->set('auth_user_id', (int) $user['id']);

        return true;
    }

    /**
     * @return array{id:int,full_name:string,email:string,role:string}|null
     */
    public function currentUser(): ?array
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) || $userId < 1) {
            return null;
        }

        $row = $this->db->fetchRow(
            'SELECT id, full_name, email, role, is_active, email_verified_at FROM users WHERE id = ?',
            [$userId]
        );

        if ($row === null) {
            $this->session->delete('auth_user_id');
            return null;
        }

        $user = $row->getData();
        if ((int) ($user['is_active'] ?? 0) !== 1
            || ($user['email_verified_at'] ?? null) === null
            || !in_array($user['role'] ?? null, ['user', 'manager', 'admin'], true)
        ) {
            $this->session->delete('auth_user_id');
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'full_name' => (string) $user['full_name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }

    /**
     * @return string updated, email_exists, or not_found
     */
    public function updateProfile(int $userId, string $fullName, string $email): string
    {
        $existingUser = $this->db->fetchRow(
            'SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?',
            [$email, $userId]
        );
        if ($existingUser !== null) {
            return 'email_exists';
        }

        $statement = $this->db->runQuery(
            'UPDATE users SET full_name = ?, email = ? WHERE id = ? AND is_active = 1',
            [$fullName, $email, $userId]
        );
        if ($statement->rowCount() > 0) {
            return 'updated';
        }

        return $this->db->fetchRow(
            'SELECT id FROM users WHERE id = ? AND is_active = 1',
            [$userId]
        ) === null ? 'not_found' : 'updated';
    }

    /**
     * @return string changed, invalid_current_password, or not_found
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): string
    {
        $row = $this->db->fetchRow(
            'SELECT password_hash FROM users WHERE id = ? AND is_active = 1',
            [$userId]
        );
        if ($row === null) {
            return 'not_found';
        }

        $passwordHash = $row->getData()['password_hash'] ?? null;
        if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
            return 'invalid_current_password';
        }

        $this->db->runQuery(
            'UPDATE users SET password_hash = ? WHERE id = ? AND is_active = 1',
            [password_hash($newPassword, PASSWORD_DEFAULT), $userId]
        );
        $this->session->regenerate(true);

        return 'changed';
    }

    /**
     * @return array{email_verified_at:?string,pending_email:?string}|null
     */
    public function emailStatus(int $userId): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT email_verified_at, pending_email FROM users WHERE id = ?',
            [$userId]
        );
        if ($row === null) {
            return null;
        }
        $data = $row->getData();
        return [
            'email_verified_at' => $data['email_verified_at'] !== null ? (string) $data['email_verified_at'] : null,
            'pending_email' => $data['pending_email'] !== null ? (string) $data['pending_email'] : null,
        ];
    }

    public function logout(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);
    }
}
