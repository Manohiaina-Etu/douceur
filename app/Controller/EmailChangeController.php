<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\EmailVerificationService;
use App\Utils\AuthService;
use App\Utils\AccountEmailMailer;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;

class EmailChangeController
{
    /** @var Engine */
    private $app;
    /** @var AuthService */
    private $auth;
    /** @var CsrfToken */
    private $csrf;
    /** @var EmailVerificationService */
    private $verification;
    /** @var AccountEmailMailer */
    private $emailMailer;

    public function __construct(
        Engine $app,
        AuthService $auth,
        CsrfToken $csrf,
        SimplePdo $db,
        AccountEmailMailer $emailMailer
    ) {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->verification = new EmailVerificationService($db);
        $this->emailMailer = $emailMailer;
    }

    public function request(): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(403, 'Accès interdit.', false);
            return;
        }

        $data = $this->app->request()->data->getData();
        $email = strtolower($this->field($data, 'email'));
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->halt(403, 'La session du formulaire a expiré. Réessayez.', false);
            return;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $this->app->redirect('/profile?email_error=invalid');
            return;
        }

        $result = $this->verification->requestEmailChange((int) $user['id'], $email);
        if ($result === 'email_exists') {
            $this->app->redirect('/profile?email_error=exists');
            return;
        }
        if ($result === 'not_found') {
            $this->app->halt(404, 'Compte introuvable.', false);
            return;
        }
        if ($result === 'unchanged') {
            $this->app->redirect('/profile?email_error=unchanged');
            return;
        }

        $issued = $this->verification->issueForUser((int) $user['id'], 'email_change');
        if ($issued['status'] === 'limited') {
            $this->csrf->rotate();
            $this->app->redirect('/profile?email_error=limited');
            return;
        }
        if ($issued['status'] !== 'created') {
            $this->app->halt(409, 'La demande de changement d’adresse n’est plus disponible.', false);
            return;
        }

        $deliveryFailed = false;
        try {
            $this->emailMailer->sendVerificationLink($issued['email'], $issued['token'], 'email_change');
        } catch (\RuntimeException $exception) {
            error_log('Email change verification delivery failed: ' . $exception->getMessage());
            $deliveryFailed = true;
        }

        $this->csrf->rotate();
        $this->app->redirect(
            $deliveryFailed
                ? '/profile?email_error=delivery'
                : '/profile?email_pending=1'
        );
    }

    /** @param array<string,mixed> $data */
    private function field(array $data, string $key, bool $trim = true): string
    {
        $value = $data[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }
        return $trim ? trim($value) : $value;
    }
}
