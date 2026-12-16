<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ProfileController;
use App\Controller\AuthController;
use App\Utils\AuthService;
use App\Utils\Config;
use App\Utils\CsrfToken;
use App\Utils\DatabaseFactory;
use App\Utils\AccountEmailMailer;
use flight\Engine;
use flight\net\Response;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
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
                is_active INTEGER NOT NULL DEFAULT 1,
                email_verified_at TEXT NULL,
                pending_email TEXT NULL
            )'
        );
        $this->db->exec(
            'CREATE TABLE audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NULL,
                action TEXT NOT NULL,
                entity_type TEXT NOT NULL,
                entity_id INTEGER NULL,
                details TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $this->db->exec('CREATE TABLE email_verification_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            email TEXT NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            purpose TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            used_at TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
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

    public function testSuccessfulRegistrationRedirectsToGetAndRotatesCsrfToken(): void
    {
        $csrf = new CsrfToken($this->session);
        $oldToken = $csrf->get();
        $request = new Request([
            'url' => '/register',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection([
                'csrf_token' => $oldToken,
                'full_name' => 'Mina Test',
                'email' => 'mina@example.local',
                'password' => 'long-password-123',
                'password_confirmation' => 'long-password-123',
            ]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => false,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects(self::once())->method('redirect')->with('/login?success=registered');
        $mailer = $this->createMock(AccountEmailMailer::class);
        $mailer->expects(self::once())
            ->method('sendVerificationLink')
            ->with(
                'mina@example.local',
                self::callback(static function (string $token): bool {
                    return strlen($token) >= 32;
                }),
                'registration'
            );

        $controller = new AuthController(
            $app, 
            $this->auth, 
            $csrf, 
            $this->db,
            $mailer
        );
        $controller->register();

        self::assertNotSame($oldToken, $csrf->get());
        self::assertNotNull($this->db->fetchRow('SELECT id FROM users WHERE email = ?', ['mina@example.local']));
    }

    public function testFailedLoginWritesGenericAuditEventWithoutCredentials(): void
    {
        $csrf = new CsrfToken($this->session);
        $request = new Request([
            'url' => '/login',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection([
                'csrf_token' => $csrf->get(),
                'email' => 'unknown@example.local',
                'password' => 'sensitive-password-value',
            ]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => false,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects(self::once())->method('status')->with(422);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->expects(self::once())
            ->method('render')
            ->with(
                'auth/login',
                self::callback(static function (array $data): bool {
                    return $data['error'] === 'Adresse e-mail ou mot de passe incorrect.';
                })
            );

        $controller = new AuthController(
            $app,
            $this->auth,
            $csrf,
            $this->db,
            $this->createMock(AccountEmailMailer::class)
        );
        $controller->login();

        $row = $this->db->fetchRow('SELECT user_id, action, details FROM audit_logs');
        self::assertNotNull($row);
        $event = $row->getData();
        self::assertNull($event['user_id']);
        self::assertSame('LOGIN_FAILED', $event['action']);
        self::assertStringNotContainsString('unknown@example.local', $event['details']);
        self::assertStringNotContainsString('sensitive-password-value', $event['details']);
    }

    public function testAuthenticationIsBlockedUntilEmailIsVerified(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        self::assertFalse($this->auth->authenticate('mina@example.local', 'long-password-123'));

        $this->db->runQuery('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email = ?', ['mina@example.local']);
        self::assertTrue($this->auth->authenticate('mina@example.local', 'long-password-123'));
    }

    public function testAuthenticationRegeneratesSessionAndLoadsActiveUser(): void
    {
        $this->auth->register('Mina Test', 'mina@example.local', 'long-password-123');
        $this->db->runQuery('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email = ?', ['mina@example.local']);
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

    public function testProfileUpdateIgnoresSubmittedRoleField(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        $this->db->runQuery('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email = ?', ['mina@example.local']);
        self::assertTrue($this->auth->authenticate('mina@example.local', 'long-password-123'));
        $csrf = new CsrfToken($this->session);
        $token = $csrf->get();
        $request = new Request([
            'url' => '/profile',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection([
                'csrf_token' => $token,
                'full_name' => 'Mina Updated',
                'email' => 'mina.updated@example.local',
                'role' => 'admin',
            ]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => false,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects(self::once())
            ->method('redirect')
            ->with('/profile?success=profile');

        $controller = new ProfileController($app, $this->auth, $csrf);
        $controller->update();

        self::assertSame([
            'id' => 1,
            'full_name' => 'Mina Updated',
            'email' => 'mina@example.local',
            'role' => 'user',
        ], $this->auth->currentUser());
    }

    public function testRegistrationReturnsFieldErrorsAndRetainsNonSensitiveInput(): void
    {
        $csrf = new CsrfToken($this->session);
        $request = new Request([
            'url' => '/register',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => 'PHPUnit',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection([
                'csrf_token' => $csrf->get(),
                'full_name' => 'A',
                'email' => 'invalid-email',
                'password' => 'short',
                'password_confirmation' => 'different',
            ]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => false,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects(self::once())->method('status')->with(422);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->expects(self::once())
            ->method('render')
            ->with(
                'auth/register',
                self::callback(static function (array $data): bool {
                    return isset(
                        $data['errors']['full_name'],
                        $data['errors']['email'],
                        $data['errors']['password'],
                        $data['errors']['password_confirmation']
                    )
                        && $data['values']['full_name'] === 'A'
                        && $data['values']['email'] === 'invalid-email';
                })
            );

        $controller = new AuthController(
            $app,
            $this->auth,
            $csrf,
            $this->db,
            $this->createMock(AccountEmailMailer::class)
        );
        $controller->register();
    }

    public function testProfileUpdateDoesNotChangeTheEmailAddress(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        self::assertTrue($this->auth->register('Lova Test', 'lova@example.local', 'long-password-456'));

        self::assertSame('updated', $this->auth->updateProfile(1, 'Mina Updated', 'mina@example.local'));
        $row = $this->db->fetchRow('SELECT email FROM users WHERE id = 1');
        self::assertNotNull($row);
        self::assertSame('mina@example.local', $row->getData()['email']);
    }

    public function testProfileUpdateRejectsAnEmailAlreadyOwnedByAnotherUser(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        self::assertTrue($this->auth->register('Lova Test', 'lova@example.local', 'long-password-456'));

        self::assertSame(
            'email_exists',
            $this->auth->updateProfile(1, 'Mina Updated', 'LOVA@example.local')
        );
    }

    public function testPasswordChangeVerifiesCurrentPasswordAndRegeneratesSession(): void
    {
        self::assertTrue($this->auth->register('Mina Test', 'mina@example.local', 'long-password-123'));
        $this->db->runQuery('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email = ?', ['mina@example.local']);
        self::assertTrue($this->auth->authenticate('mina@example.local', 'long-password-123'));
        $oldSessionId = $this->session->id();

        self::assertSame(
            'invalid_current_password',
            $this->auth->changePassword(1, 'wrong-password', 'new-long-password-456')
        );
        self::assertSame(
            'changed',
            $this->auth->changePassword(1, 'long-password-123', 'new-long-password-456')
        );
        self::assertNotSame($oldSessionId, $this->session->id());
        self::assertTrue($this->auth->authenticate('mina@example.local', 'new-long-password-456'));
    }
}
