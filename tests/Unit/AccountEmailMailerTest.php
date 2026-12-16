<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\AccountEmailMailer;
use PHPUnit\Framework\TestCase;

class AccountEmailMailerTest extends TestCase
{
    public function testProductionDeliveryRequiresSmtpConfiguration(): void
    {
        $mailer = new AccountEmailMailer(new Config([
            'app' => ['env' => 'production', 'public_url' => 'https://douceur.example'],
            'mail' => [],
        ]));

        $this->expectException(\RuntimeException::class);
        $mailer->sendPasswordResetLink('client@example.test', 'test-token');
    }

    public function testVerificationLinkRequiresHttpsOutsideDevelopment(): void
    {
        $mailer = new AccountEmailMailer(new Config([
            'app' => ['env' => 'production', 'public_url' => 'http://douceur.example'],
        ]));

        $this->expectException(\RuntimeException::class);
        $mailer->sendVerificationLink('client@example.test', 'test-token', 'registration');
    }
}
