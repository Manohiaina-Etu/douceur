<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\EmailVerificationService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class EmailVerificationTest extends TestCase
{
    /** @var string */
    private $dbPath;
    /** @var SimplePdo */
    private $db;
    /** @var EmailVerificationService */
    private $verification;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_email_verify_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            email_verified_at TEXT NULL,
            pending_email TEXT NULL,
            is_active INTEGER NOT NULL DEFAULT 1
        )');
        $this->db->exec('CREATE TABLE email_verification_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            email TEXT NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            purpose TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            used_at TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )');
        $this->db->exec("INSERT INTO users (id,email,email_verified_at,pending_email,is_active)
            VALUES (1,'user@example.test',NULL,NULL,1)");
        $this->verification = new EmailVerificationService($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->verification, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegistrationEmailTokenVerifiesOnlyOnce(): void
    {
        $issued = $this->verification->issueForUser(1, 'registration');
        if ($issued['status'] !== 'created') {
            self::fail('A registration verification token should have been created.');
        }
        $token = $issued['token'];

        self::assertSame('verified', $this->verification->verify($token));
        self::assertSame('invalid', $this->verification->verify($token));

        $status = $this->verification->status(1);
        self::assertNotNull($status);
        self::assertNotNull($status['email_verified_at']);
    }

    public function testEmailChangeKeepsOldEmailUntilNewAddressIsVerified(): void
    {
        self::assertSame('pending', $this->verification->requestEmailChange(1, 'new@example.test'));
        $before = $this->verification->status(1);
        self::assertNotNull($before);
        self::assertSame('user@example.test', $before['email']);
        self::assertSame('new@example.test', $before['pending_email']);

        $issued = $this->verification->issueForUser(1, 'email_change');
        if ($issued['status'] !== 'created') {
            self::fail('An email-change verification token should have been created.');
        }
        self::assertSame('verified', $this->verification->verify($issued['token']));

        $after = $this->verification->status(1);
        self::assertNotNull($after);
        self::assertSame('new@example.test', $after['email']);
        self::assertNull($after['pending_email']);
    }

    public function testVerificationRequestsAreLimitedToThreePerUserAndPurpose(): void
    {
        for ($request = 0; $request < 3; $request++) {
            $issued = $this->verification->issueForUser(1, 'registration');
            self::assertSame('created', $issued['status']);
        }

        self::assertSame('limited', $this->verification->issueForUser(1, 'registration')['status']);
        $this->db->runQuery('UPDATE users SET pending_email = ? WHERE id = ?', ['new@example.test', 1]);
        self::assertSame('created', $this->verification->issueForUser(1, 'email_change')['status']);
    }
}
