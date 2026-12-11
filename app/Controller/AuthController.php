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
            'error' => null,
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
            $this->renderRegister('La session du formulaire a expiré. Réessayez.', $values);
            return;
        }

        if (strlen($values['full_name']) < 2
            || strlen($values['full_name']) > 120
            || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false
            || strlen($values['email']) > 254
            || strlen($password) < 12
            || strlen($password) > 72
            || $password !== $passwordConfirmation
        ) {
            $this->app->response()->status(422);
            $this->renderRegister(
                'Vérifiez votre nom, votre adresse e-mail et votre mot de passe (12 à 72 caractères).',
                $values
            );
            return;
        }

        if (!$this->auth->register($values['full_name'], $values['email'], $password)) {
            $this->app->response()->status(422);
            $this->renderRegister('Impossible de créer un compte avec ces informations.', $values);
            return;
        }

        $this->app->render('auth/login', [
            'csrfToken' => $this->csrf->rotate(),
            'error' => null,
            'success' => 'Votre compte a été créé. Vous pouvez vous connecter.',
            'email' => $values['email'],
        ]);
    }

    public function showLogin(): void
    {
        $this->app->render('auth/login', [
            'csrfToken' => $this->csrf->get(),
            'error' => null,
            'success' => null,
            'email' => '',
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
        $this->app->redirect('/login');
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
     */
    private function renderRegister(string $error, array $values): void
    {
        $this->app->render('auth/register', [
            'csrfToken' => $this->csrf->get(),
            'error' => $error,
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
        ]);
    }
}
