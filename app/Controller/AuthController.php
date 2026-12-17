<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\CsrfToken;
use flight\Engine;
use flight\database\SimplePdo;
use App\Model\PasswordReset;
use App\Model\AuditLog;
use App\Utils\EmailVerificationService;
use App\Utils\AccountEmailMailer;
use App\Utils\Config;
use App\Model\PasswordReset;

class AuthController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var CsrfToken */
    private $csrf;

    /** @var PasswordReset */
    private $passwordReset;

    /** @var EmailVerificationService */
    private $emailVerification;

    /** @var AccountEmailMailer */
    private $emailMailer;

    /** @var AuditLog */
    private $auditLog;

    public function __construct(
        Engine $app,
        AuthService $auth,
        CsrfToken $csrf,
        SimplePdo $db,
        AccountEmailMailer $emailMailer
    ) {
    /** @var Config */
    private $config;

    public function __construct(Engine $app, AuthService $auth, CsrfToken $csrf, SimplePdo $db, Config $config)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->passwordReset = new PasswordReset($db);
        $this->emailVerification = new EmailVerificationService($db);
        $this->emailMailer = $emailMailer;
        $this->auditLog = new AuditLog($db);
        $this->config = $config;
    }

    public function showRegister(): void
    {
        $this->app->render('auth/register', [
            'csrfToken' => $this->csrf->get(),
            'errors' => [],
            'formError' => null,
            'values' => ['full_name' => '', 'email' => ''],
        ]);
    }

    public function register(): void
    {
        $data = $this->app->request()->data->getData();
        $values = [
            'full_name' => $this->field($data, 'full_name'),
            'email' => strtolower($this->field($data, 'email')),
        ];
        $password = $this->field($data, 'password', false);
        $passwordConfirmation = $this->field($data, 'password_confirmation', false);

        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->renderRegister($values, [], 'La session du formulaire a expiré. Réessayez.');
            return;
        }

        $errors = [];
        if (strlen($values['full_name']) < 2 || strlen($values['full_name']) > 120) {
            $errors['full_name'] = 'Saisissez un nom de 2 à 120 caractères.';
        }
        if (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false
            || strlen($values['email']) > 254
        ) {
            $errors['email'] = 'Saisissez une adresse e-mail valide (254 caractères maximum).';
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            $errors['password'] = 'Le mot de passe doit contenir entre 12 et 72 caractères.';
        }
        if ($password !== $passwordConfirmation) {
            $errors['password_confirmation'] = 'La confirmation du mot de passe ne correspond pas.';
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderRegister($values, $errors, null);
            return;
        }

        if (!$this->auth->register($values['full_name'], $values['email'], $password)) {
            $this->app->response()->status(422);
            $this->renderRegister(
                $values,
                ['email' => 'Impossible de créer un compte avec cette adresse e-mail.'],
                null
            );
            return;
        }

        $deliveryFailed = false;
        $userId = $this->emailVerification->unverifiedUserId($values['email']);
        if ($userId !== null) {
            $issued = $this->emailVerification->issueForUser($userId, 'registration');
            if ($issued['status'] === 'created') {
                try {
                    $this->emailMailer->sendVerificationLink(
                        $issued['email'],
                        $issued['token'],
                        'registration'
                    );
                } catch (\RuntimeException $exception) {
                    error_log('Registration verification email delivery failed: ' . $exception->getMessage());
                    $deliveryFailed = true;
                }
            }
        }

        $this->csrf->rotate();
        $this->app->redirect(
            $deliveryFailed
                ? '/login?success=verification_delivery_failed'
                : '/login?success=registered'
        );
    }

    public function showLogin(): void
    {
        $query = $this->app->request()->query->getData();
        $successMessages = [
            'registered' => 'Votre compte a été créé. Vérifiez votre adresse e-mail avant de vous connecter.',
            'verification_delivery_failed' => 'Votre compte a été créé, mais le lien de vérification n’a pas pu être envoyé. Réessayez avec le lien de renvoi.',
            'logout' => 'Vous êtes déconnecté.',
            'password_reset' => 'Votre mot de passe a été modifié. Vous pouvez vous connecter.',
            'email_verified' => 'Votre adresse e-mail a été vérifiée. Vous pouvez vous connecter.',
        ];
        $successKey = $this->field($query, 'success');

        $this->app->render('auth/login', [
            'csrfToken' => $this->csrf->get(),
            'error' => null,
            'success' => $successMessages[$successKey] ?? null,
            'email' => '',
            'emailError' => null,
        ]);
    }

    public function login(): void
    {
        $data = $this->app->request()->data->getData();
        $email = strtolower($this->field($data, 'email'));
        $password = $this->field($data, 'password', false);

        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->renderLogin('La session du formulaire a expiré. Réessayez.', $email);
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $this->app->response()->status(422);
            $this->app->render('auth/login', [
                'csrfToken' => $this->csrf->get(),
                'error' => null,
                'success' => null,
                'email' => $email,
                'emailError' => 'Saisissez une adresse e-mail valide (254 caractères maximum).',
            ]);
            return;
        }

        if (!$this->auth->authenticate($email, $password)) {
            $this->auditLog->recordLoginFailure();
            $this->app->response()->status(422);
            $this->renderLogin('Adresse e-mail ou mot de passe incorrect.', $email);
            return;
        }

        $this->csrf->rotate();
        $this->app->redirect('/dashboard');
    }

    public function showResendVerification(): void
    {
        $query = $this->app->request()->query->getData();
        $this->app->render('auth/resend_verification', [
            'csrfToken' => $this->csrf->get(),
            'email' => '',
            'sent' => $this->field($query, 'sent') === '1',
            'verified' => false,
            'error' => null,
        ]);
    }

    public function resendVerification(): void
    {
        $data = $this->app->request()->data->getData();
        $email = strtolower($this->field($data, 'email'));
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->app->render('auth/resend_verification', [
                'csrfToken' => $this->csrf->get(),
                'email' => $email,
                'sent' => false,
                'verified' => false,
                'error' => 'La session du formulaire a expiré. Réessayez.',
            ]);
            return;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254) {
            $userId = $this->emailVerification->unverifiedUserId($email);
            if ($userId !== null) {
                $issued = $this->emailVerification->issueForUser($userId, 'registration');
                if ($issued['status'] === 'created') {
                    try {
                        $this->emailMailer->sendVerificationLink(
                            $issued['email'],
                            $issued['token'],
                            'registration'
                        );
                    } catch (\RuntimeException $exception) {
                        error_log('Verification resend email delivery failed: ' . $exception->getMessage());
                    }
                }
            }
        }

        $this->csrf->rotate();
        $this->app->render('auth/resend_verification', [
            'csrfToken' => $this->csrf->get(),
            'email' => '',
            'sent' => true,
            'verified' => false,
            'error' => null,
        ]);
    }

    public function verifyEmail(): void
    {
        $query = $this->app->request()->query->getData();
        $token = $this->field($query, 'token', false);
        $result = $this->emailVerification->verify($token);
        if ($result === 'verified') {
            $this->app->redirect('/login?success=email_verified');
            return;
        }
        $this->app->render('auth/verify_email_result', [
            'verified' => false,
            'message' => $result === 'email_exists'
                ? 'Cette adresse e-mail est déjà utilisée par un autre compte.'
                : 'Ce lien est invalide, expiré ou déjà utilisé. Demandez un nouveau lien.',
        ]);
    }

    public function showForgotPassword(): void
    {
        $this->app->render('auth/forgot_password', [
            'csrfToken' => $this->csrf->get(),
            'email' => '',
            'error' => null,
            'sent' => false,
        ]);
    }

    public function requestPasswordReset(): void
    {
        $data = $this->app->request()->data->getData();
        $email = strtolower($this->field($data, 'email'));
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->app->render('auth/forgot_password', [
                'csrfToken' => $this->csrf->get(),
                'email' => $email,
                'error' => 'La session du formulaire a expiré. Réessayez.',
                'sent' => false,
            ]);
            return;
        }

        // The response is deliberately identical for known, unknown and rate-limited addresses.
        if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($email) <= 254) {
            $result = $this->passwordReset->issue($email);
            if ($result['status'] === 'created') {
                try {
                    $this->emailMailer->sendPasswordResetLink(
                        $email,
                        $result['token']
                    );
                } catch (\RuntimeException $exception) {
                    error_log('Password reset email delivery failed: ' . $exception->getMessage());
                }
            if ($result['status'] === 'created' && isset($result['token'])
                && $this->config->env() === 'development'
            ) {
                $link = $this->app->get('flight.base_url') . 'reset_password?token=' . rawurlencode($result['token']);
                $this->writeResetLog($email, $link);
            }
        }

        $this->csrf->rotate();
        $this->app->render('auth/forgot_password', [
            'csrfToken' => $this->csrf->get(),
            'email' => '',
            'error' => null,
            'sent' => true,
        ]);
    }

    public function showResetPassword(): void
    {
        $query = $this->app->request()->query->getData();
        $token = $this->field($query, 'token', false);
        $valid = $this->passwordReset->isValid($token);
        $this->app->render('auth/reset_password', [
            'csrfToken' => $this->csrf->get(),
            'token' => $token,
            'validToken' => $valid,
            'errors' => [],
            'success' => null,
        ]);
    }

    public function resetPassword(): void
    {
        $data = $this->app->request()->data->getData();
        $token = $this->field($data, 'token', false);
        $password = $this->field($data, 'password', false);
        $confirmation = $this->field($data, 'password_confirmation', false);

        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->app->render('auth/reset_password', [
                'csrfToken' => $this->csrf->get(),
                'token' => $token,
                'validToken' => $this->passwordReset->isValid($token),
                'errors' => [],
                'success' => null,
                'formError' => 'La session du formulaire a expiré. Réessayez.',
            ]);
            return;
        }

        $errors = [];
        if (strlen($password) < 12 || strlen($password) > 72) {
            $errors['password'] = 'Le mot de passe doit contenir entre 12 et 72 caractères.';
        }
        if ($password !== $confirmation) {
            $errors['password_confirmation'] = 'La confirmation du mot de passe ne correspond pas.';
        }
        if (!$this->passwordReset->isValid($token)) {
            $this->app->response()->status(422);
            $this->app->render('auth/reset_password', [
                'csrfToken' => $this->csrf->get(),
                'token' => $token,
                'validToken' => false,
                'errors' => $errors,
                'success' => null,
                'formError' => 'Ce lien est invalide, expiré ou déjà utilisé. Demandez un nouveau lien.',
            ]);
            return;
        }
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->app->render('auth/reset_password', [
                'csrfToken' => $this->csrf->get(),
                'token' => $token,
                'validToken' => true,
                'errors' => $errors,
                'success' => null,
            ]);
            return;
        }

        if (!$this->passwordReset->consume($token, $password)) {
            $this->app->response()->status(422);
            $this->app->render('auth/reset_password', [
                'csrfToken' => $this->csrf->get(),
                'token' => '',
                'validToken' => false,
                'errors' => [],
                'success' => null,
                'formError' => 'Ce lien est invalide, expiré ou déjà utilisé. Demandez un nouveau lien.',
            ]);
            return;
        }

        $this->csrf->rotate();
        $this->app->redirect('/login?success=password_reset');
    }

    private function writeResetLog(string $email, string $link): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $logDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'log';
        if (!is_dir($logDirectory)) {
            mkdir($logDirectory, 0700, true);
        }
        $entry = sprintf(
            "[%s] Password reset requested for %s\\n%s\\n\\n",
            date('Y-m-d H:i:s'),
            $email,
            $link
        );
        $path = $logDirectory . DIRECTORY_SEPARATOR . 'password-reset.log';
        file_put_contents($path, $entry, FILE_APPEND | LOCK_EX);
        @chmod($path, 0600);
    }

    public function logout(): void
    {
        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $this->auth->logout();
        $this->csrf->rotate();
        $this->app->redirect('/login?success=logout');
    }

    /**
     * @param array<string,mixed> $data
     */
    private function field(array $data, string $key, bool $trim = true): string
    {
        $value = $data[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }

        return $trim ? trim($value) : $value;
    }

    /**
     * @param array{full_name:string,email:string} $values
     * @param array<string,string> $errors
     */
    private function renderRegister(array $values, array $errors, ?string $formError): void
    {
        $this->app->render('auth/register', [
            'csrfToken' => $this->csrf->get(),
            'errors' => $errors,
            'formError' => $formError,
            'values' => $values,
        ]);
    }

    private function renderLogin(string $error, string $email): void
    {
        $this->app->render('auth/login', [
            'csrfToken' => $this->csrf->get(),
            'error' => $error,
            'success' => null,
            'email' => $email,
            'emailError' => null,
        ]);
    }
}
