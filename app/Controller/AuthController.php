<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\CsrfToken;
use flight\Engine;

class AuthController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, AuthService $auth, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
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

        $this->csrf->rotate();
        $this->app->redirect('/login?success=registered');
    }

    public function showLogin(): void
    {
        $query = $this->app->request()->query->getData();
        $successMessages = [
            'registered' => 'Votre compte a été créé. Vous pouvez vous connecter.',
            'logout' => 'Vous êtes déconnecté.',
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
            $this->app->response()->status(422);
            $this->renderLogin('Adresse e-mail ou mot de passe incorrect.', $email);
            return;
        }

        $this->csrf->rotate();
        $this->app->redirect('/dashboard');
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
