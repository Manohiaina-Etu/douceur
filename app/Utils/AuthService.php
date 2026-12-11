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
            'SELECT id, password_hash, role, is_active FROM users WHERE email = ?',
            [$email]
        );

        if ($row === null) {
            return false;
        }

        $user = $row->getData();
        $passwordHash = $user['password_hash'] ?? null;
        if ((int) ($user['is_active'] ?? 0) !== 1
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
            'SELECT id, full_name, email, role, is_active FROM users WHERE id = ?',
            [$userId]
        );

        if ($row === null) {
            $this->session->delete('auth_user_id');
            return null;
        }

        $user = $row->getData();
        if ((int) ($user['is_active'] ?? 0) !== 1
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

    public function logout(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);
    }
}
