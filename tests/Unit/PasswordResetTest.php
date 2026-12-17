<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\PasswordReset;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class PasswordResetTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var PasswordReset */
    private $passwordReset;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_password_reset_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1
        )');
        $this->db->exec('CREATE TABLE password_reset_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            email_hash CHAR(64) NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            used_at TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )');
        $this->db->exec("INSERT INTO users (id,email,password_hash,is_active)
            VALUES (1,'client@example.com','" . password_hash('OldPassword123', PASSWORD_DEFAULT) . "',1)");
        $this->passwordReset = new PasswordReset($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->passwordReset, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testIssuedTokenIsStoredHashedAndCanOnlyBeUsedOnce(): void
    {
        $issued = $this->passwordReset->issue('client@example.com');
        if ($issued['status'] !== 'created') {
            self::fail('A password reset token should have been created.');
        }
        $token = $issued['token'];

        $stored = $this->db->fetchRow('SELECT token_hash FROM password_reset_tokens WHERE user_id = 1');
        self::assertNotNull($stored);
        self::assertSame('created', $issued['status']);
        self::assertArrayHasKey('token', $issued);
        $token = (string) $issued['token'];

        $stored = $this->db->fetchRow('SELECT token_hash FROM password_reset_tokens WHERE user_id = 1');
        self::assertNotSame($token, (string) $stored->getData()['token_hash']);
        self::assertTrue($this->passwordReset->isValid($token));

        self::assertTrue($this->passwordReset->consume($token, 'NewPassword123'));
        self::assertFalse($this->passwordReset->isValid($token));
        self::assertFalse($this->passwordReset->consume($token, 'AnotherPassword123'));

        $user = $this->db->fetchRow('SELECT password_hash FROM users WHERE id = 1');
        self::assertNotNull($user);
        self::assertTrue(password_verify('NewPassword123', (string) $user->getData()['password_hash']));
    }

    public function testUnknownEmailDoesNotReceiveAUsableToken(): void
    {
        $issued = $this->passwordReset->issue('unknown@example.com');
        self::assertSame('unknown', $issued['status']);
        self::assertArrayNotHasKey('token', $issued);
        $count = $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM password_reset_tokens WHERE user_id IS NOT NULL'
        );
        self::assertNotNull($count);
        self::assertSame(0, (int) $count->getData()['total']);
    }

    public function testExpiredTokenCannotBeValidatedOrConsumed(): void
    {
        $issued = $this->passwordReset->issue('client@example.com');
        if ($issued['status'] !== 'created') {
            self::fail('A password reset token should have been created.');
        }

        $this->db->runQuery(
            "UPDATE password_reset_tokens SET expires_at = datetime('now', '-1 minute') WHERE token_hash = ?",
            [hash('sha256', $issued['token'])]
        );

        self::assertFalse($this->passwordReset->isValid($issued['token']));
        self::assertFalse($this->passwordReset->consume($issued['token'], 'NewPassword123'));

        $user = $this->db->fetchRow('SELECT password_hash FROM users WHERE id = 1');
        self::assertNotNull($user);
        self::assertTrue(password_verify('OldPassword123', (string) $user->getData()['password_hash']));
        self::assertSame(0, (int) $this->db->fetchRow(
            'SELECT COUNT(*) AS total FROM password_reset_tokens WHERE user_id IS NOT NULL'
        )->getData()['total']);
    }

    public function testRequestsAreLimitedPerEmailWithinTheWindow(): void
    {
        $this->passwordReset->issue('client@example.com');
        $this->passwordReset->issue('client@example.com');
        $this->passwordReset->issue('client@example.com');
        $limited = $this->passwordReset->issue('client@example.com');
        self::assertSame('limited', $limited['status']);
    }
}
