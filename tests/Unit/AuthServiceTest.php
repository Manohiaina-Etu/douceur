<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Session;
use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $sessionPath;

    /** @var \flight\database\SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var AuthService */
    private $auth;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_auth_' . uniqid('', true) . '.sqlite';
        $this->sessionPath = sys_get_temp_dir() . '/douceur_sessions_' . uniqid('', true);
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $this->db = DatabaseFactory::create($config);
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->session = new Session([
            'test_mode' => true,
            'save_path' => $this->sessionPath,
        ]);
        $this->auth = new AuthService($this->db, $this->session);
    }

    protected function tearDown(): void
    {
        unset($this->auth, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }

        if (is_dir($this->sessionPath)) {
            $files = glob($this->sessionPath . DIRECTORY_SEPARATOR . '*');
            if ($files !== false) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }
            rmdir($this->sessionPath);
        }
    }

    public function testRegistrationHashesPasswordAndAlwaysAssignsUserRole(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        self::assertFalse($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));

        $user = $this->auth->currentUser();
        self::assertNull($user);

        $row = $this->db->fetchRow(
            'SELECT password_hash, role FROM users WHERE email = ?',
            ['mina@example.local']
        );
        self::assertNotNull($row);
        $data = $row->getData();
        self::assertSame('user', $data['role']);
        self::assertNotSame('long-password-123', $data['password_hash']);
        self::assertTrue(password_verify('long-password-123', $data['password_hash']));
    }

    public function testAuthenticationRegeneratesSessionAndLoadsActiveUser(): void
    {
        $this->auth->register('Mina Test', 'mina@example.local', 'long-password-123');
        $oldSessionId = $this->session->id();

        self::assertFalse($this->auth->authenticate('mina@example.local', 'incorrect-password'));
        self::assertTrue($this->auth->authenticate('mina@example.local', 'long-password-123'));
        self::assertNotSame($oldSessionId, $this->session->id());
        self::assertSame([
            'id' => 1,
            'full_name' => 'Mina Test',
            'email' => 'mina@example.local',
            'role' => 'user',
        ], $this->auth->currentUser());

        $this->auth->logout();
        self::assertNull($this->auth->currentUser());
    }
}
