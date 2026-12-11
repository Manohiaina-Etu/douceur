<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\CsrfToken;
use flight\Session;
use PHPUnit\Framework\TestCase;

class CsrfTokenTest extends TestCase
{
    /** @var string */
    private $sessionPath;

    protected function setUp(): void
    {
        $this->sessionPath = sys_get_temp_dir() . '/douceur_csrf_' . uniqid('', true);
    }

    protected function tearDown(): void
    {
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

    public function testTokensAreRandomValidatedAndRotatable(): void
    {
        $session = new Session([
            'test_mode' => true,
            'save_path' => $this->sessionPath,
        ]);
        $csrf = new CsrfToken($session);

        $firstToken = $csrf->get();
        self::assertSame(64, strlen($firstToken));
        self::assertTrue($csrf->isValid($firstToken));
        self::assertFalse($csrf->isValid('invalid-token'));

        $secondToken = $csrf->rotate();
        self::assertNotSame($firstToken, $secondToken);
        self::assertFalse($csrf->isValid($firstToken));
        self::assertTrue($csrf->isValid($secondToken));
    }
}
