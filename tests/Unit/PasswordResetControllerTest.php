<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfToken;
use App\Utils\DatabaseFactory;
use App\Utils\AccountEmailMailer;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class PasswordResetControllerTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var \flight\database\SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var CsrfToken */
    private $csrf;

    /** @var AuthService */
    private $auth;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/douceur_reset_controller_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1
        )');
        $this->db->exec('CREATE TABLE password_reset_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            email_hash CHAR(64) NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            used_at TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $this->db->runQuery(
            'INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?)',
            ['Client Douceur', 'client@example.test', password_hash('OldPassword123', PASSWORD_DEFAULT), 'user', 1]
        );

        $this->session = new Session(['test_mode' => true]);
        $this->csrf = new CsrfToken($this->session);
        $this->auth = new AuthService($this->db, $this->session);
    }

    protected function tearDown(): void
    {
        unset($this->auth, $this->db);
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testKnownAndUnknownEmailsReceiveTheSameResponse(): void
    {
        $mailer = $this->createMock(AccountEmailMailer::class);
        $mailer->expects(self::once())
            ->method('sendPasswordResetLink')
            ->with(
                'client@example.test',
                self::callback(static function (string $token): bool {
                    return strlen($token) >= 32;
                })
            );

        $emails = ['client@example.test', 'unknown@example.test'];
        $requestIndex = 0;
        $rendered = [];
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render'])
            ->getMock();
        $app->method('request')->willReturnCallback(function () use (&$requestIndex, $emails): Request {
            $email = $emails[$requestIndex++];
            return $this->makeRequest($email, $this->csrf->get());
        });
        $app->expects(self::exactly(2))
            ->method('render')
            ->willReturnCallback(static function (string $template, array $data) use (&$rendered): void {
                self::assertSame('auth/forgot_password', $template);
                $rendered[] = [
                    'sent' => $data['sent'],
                    'error' => $data['error'],
                    'email' => $data['email'],
                ];
            });

        $controller = new AuthController(
            $app,
            $this->auth,
            $this->csrf,
            $this->db,
            $mailer
        );
        $controller->requestPasswordReset();
        $controller->requestPasswordReset();

        self::assertCount(2, $rendered);
        self::assertSame($rendered[0], $rendered[1]);
        self::assertSame(['sent' => true, 'error' => null, 'email' => ''], $rendered[0]);
    }

    /**
     * @param string $email
     */
    private function makeRequest(string $email, string $csrfToken): Request
    {
        return new Request([
            'url' => '/forgot_password',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'https',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection([
                'csrf_token' => $csrfToken,
                'email' => $email,
            ]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => true,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'douceur.example',
            'servername' => 'douceur.example',
        ]);
    }
}
