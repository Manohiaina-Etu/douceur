<?php

declare(strict_types=1);

namespace App\Utils;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

class AccountEmailMailer
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function sendPasswordResetLink(string $recipient, string $token): void
    {
        $resetUrl = $this->actionUrl('reset_password', $token);
        $this->deliver(
            $recipient,
            $resetUrl,
            'Réinitialisation de votre mot de passe — Douceur',
            "Bonjour,\n\n"
                . "Pour choisir un nouveau mot de passe, ouvrez ce lien :\n"
                . $resetUrl
                . "\n\nCe lien est valable pendant 30 minutes et ne peut être utilisé qu'une fois.\n"
                . "Si vous n'avez pas demandé cette réinitialisation, ignorez ce message.",
            'password-reset.log',
            'Password reset'
        );
    }

    public function sendVerificationLink(string $recipient, string $token, string $purpose): void
    {
        if (!in_array($purpose, ['registration', 'email_change'], true)) {
            throw new \InvalidArgumentException('Unsupported email verification purpose.');
        }

        $verificationUrl = $this->actionUrl('verify-email', $token);
        $instruction = $purpose === 'email_change'
            ? 'Pour confirmer votre nouvelle adresse e-mail, ouvrez ce lien :'
            : 'Pour confirmer votre adresse e-mail, ouvrez ce lien :';
        $this->deliver(
            $recipient,
            $verificationUrl,
            'Vérification de votre adresse e-mail — Douceur',
            "Bonjour,\n\n"
                . $instruction
                . "\n"
                . $verificationUrl
                . "\n\nCe lien est valable pendant 60 minutes et ne peut être utilisé qu'une fois.\n"
                . "Si vous n'avez pas demandé cette vérification, ignorez ce message.",
            'email-verification.log',
            'Email verification'
        );
    }

    private function actionUrl(string $route, string $token): string
    {
        $publicUrl = rtrim(trim((string) $this->config->get('app.public_url', '')), '/');
        if ($publicUrl === '' && $this->config->env() === 'development') {
            $publicUrl = 'http://localhost:8000';
        }

        $parts = parse_url($publicUrl);
        if (filter_var($publicUrl, FILTER_VALIDATE_URL) === false
            || !is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)
            || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \RuntimeException('APP_PUBLIC_URL must be an absolute URL origin.');
        }
        if ($this->config->env() !== 'development' && strtolower((string) $parts['scheme']) !== 'https') {
            throw new \RuntimeException('APP_PUBLIC_URL must use HTTPS outside development.');
        }

        return $publicUrl . $this->config->baseUrl()
            . $route . '?token=' . rawurlencode($token);
    }

    private function deliver(
        string $recipient,
        string $url,
        string $subject,
        string $body,
        string $logFile,
        string $logLabel
    ): void {
        if ($this->config->env() === 'development') {
            $this->writeDevelopmentLog($logFile, $logLabel, $recipient, $url);
            return;
        }

        $host = trim((string) $this->config->get('mail.host', ''));
        $username = trim((string) $this->config->get('mail.username', ''));
        $password = (string) $this->config->get('mail.password', '');
        $fromAddress = trim((string) $this->config->get('mail.from_address', ''));
        $fromName = trim((string) $this->config->get('mail.from_name', 'Douceur'));
        $port = filter_var($this->config->get('mail.port', 587), FILTER_VALIDATE_INT);
        $encryption = strtolower(trim((string) $this->config->get('mail.encryption', 'tls')));

        if ($host === '' || $username === '' || $password === '' || $fromAddress === ''
            || $port === false || $port < 1 || $port > 65535
            || !in_array($encryption, ['tls', 'ssl'], true)
        ) {
            throw new \RuntimeException('SMTP configuration is incomplete or invalid.');
        }

        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->Port = $port;
            $mailer->SMTPAuth = true;
            $mailer->Username = $username;
            $mailer->Password = $password;
            $mailer->SMTPSecure = $encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->Timeout = 10;
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->setFrom($fromAddress, $fromName);
            $mailer->addAddress($recipient);
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            $mailer->send();
        } catch (PHPMailerException $exception) {
            throw new \RuntimeException('SMTP account email delivery failed.', 0, $exception);
        }
    }

    private function writeDevelopmentLog(
        string $logFile,
        string $label,
        string $recipient,
        string $url
    ): void {
        $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'log';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the account email log directory.');
        }

        $path = $directory . DIRECTORY_SEPARATOR . $logFile;
        $entry = sprintf("[%s] %s for %s\n%s\n\n", date('Y-m-d H:i:s'), $label, $recipient, $url);
        if (file_put_contents($path, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('Unable to write the account email log.');
        }

        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0600)) {
            throw new \RuntimeException('Unable to restrict access to the account email log.');
        }
    }
}
