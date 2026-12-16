<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Controller\EmailChangeController;
use App\Utils\AccountEmailMailer;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfToken;
use App\Utils\DatabaseFactory;
use App\Utils\EmailVerificationService;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class EmailVerificationControllerTest extends TestCase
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
        $this->dbPath = sys_get_temp_dir() . '/douceur_email_controller_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            email_verified_at TEXT NULL,
            pending_email TEXT NULL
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

    public function testResendSendsOnlyForUnverifiedAccountsAndKeepsResponseGeneric(): void
    {
        $this->insertUser('Unverified', 'unverified@example.test', null);
        $this->insertUser('Verified', 'verified@example.test', '2026-12-17 00:00:00');

        $mailer = $this->createMock(AccountEmailMailer::class);
        $mailer->expects(self::once())
            ->method('sendVerificationLink')
            ->with(
                'unverified@example.test',
                self::callback(static function (string $token): bool {
                    return strlen($token) >= 32;
                }),
                'registration'
            );

        $emails = ['unverified@example.test', 'verified@example.test', 'missing@example.test'];
        $requestIndex = 0;
        $rendered = [];
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render'])
            ->getMock();
        $app->method('request')->willReturnCallback(function () use (&$requestIndex, $emails): Request {
            $email = $emails[$requestIndex++];
            return $this->makeRequest('/verify-email/resend', $email, $this->csrf->get());
        });
        $app->expects(self::exactly(3))
            ->method('render')
            ->willReturnCallback(static function (string $template, array $data) use (&$rendered): void {
                self::assertSame('auth/resend_verification', $template);
                $rendered[] = [
                    'sent' => $data['sent'],
                    'verified' => $data['verified'],
                    'error' => $data['error'],
                    'email' => $data['email'],
                ];
            });

        $controller = new AuthController($app, $this->auth, $this->csrf, $this->db, $mailer);
        $controller->resendVerification();
        $controller->resendVerification();
        $controller->resendVerification();

        self::assertCount(3, $rendered);
        self::assertSame($rendered[0], $rendered[1]);
        self::assertSame($rendered[1], $rendered[2]);
        self::assertSame(
            ['sent' => true, 'verified' => false, 'error' => null, 'email' => ''],
            $rendered[0]
        );
    }

    public function testEmailChangeSendsToPendingAddressAndKeepsCurrentAddress(): void
    {
        $this->insertUser('Client', 'current@example.test', '2026-12-17 00:00:00');
        $this->session->set('auth_user_id', 1);
        $mailer = $this->createMock(AccountEmailMailer::class);
        $mailer->expects(self::once())
            ->method('sendVerificationLink')
            ->with(
                'new@example.test',
                self::callback(static function (string $token): bool {
                    return strlen($token) >= 32;
                }),
                'email_change'
            );

        $request = $this->makeRequest(
            '/profile/email',
            'new@example.test',
            $this->csrf->get()
        );
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects(self::once())->method('redirect')->with('/profile?email_pending=1');

        $controller = new EmailChangeController($app, $this->auth, $this->csrf, $this->db, $mailer);
        $controller->request();

        $status = (new EmailVerificationService($this->db))->status(1);
        self::assertNotNull($status);
        self::assertSame('current@example.test', $status['email']);
        self::assertSame('new@example.test', $status['pending_email']);
    }

    private function insertUser(string $name, string $email, ?string $verifiedAt): void
    {
        $this->db->runQuery(
            'INSERT INTO users (full_name, email, password_hash, role, is_active, email_verified_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$name, $email, password_hash('long-password-123', PASSWORD_DEFAULT), 'user', 1, $verifiedAt]
        );
    }

    private function makeRequest(string $url, string $email, string $csrfToken): Request
    {
        return new Request([
            'url' => $url,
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
