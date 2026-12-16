<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\CsrfToken;
use flight\Engine;

class ProfileController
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

    public function show(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        $query = $this->app->request()->query->getData();
        $successMessages = [
            'profile' => 'Vos informations ont été mises à jour.',
            'password' => 'Votre mot de passe a été changé.',
        ];
        $successKey = $this->field($query, 'success');
        $successMessages['email_pending'] = 'La demande de vérification a été enregistrée pour la nouvelle adresse. Votre ancienne adresse reste active jusqu’à confirmation.';
        $emailErrorKey = $this->field($query, 'email_error');
        $emailError = [
            'invalid' => 'Saisissez une adresse e-mail valide.',
            'exists' => 'Cette adresse e-mail est déjà utilisée.',
            'unchanged' => 'Cette adresse est déjà votre adresse actuelle.',
            'limited' => 'Trop de demandes de vérification. Réessayez dans quelques minutes.',
            'delivery' => 'La nouvelle adresse est en attente, mais le lien n’a pas pu être envoyé. Vous pouvez renvoyer la demande.',
        ][$emailErrorKey] ?? null;

        $this->renderPage(
            $user,
            ['full_name' => $user['full_name'], 'email' => $user['email']],
            [],
            [],
            $emailError,
            null,
            $successMessages[$successKey] ?? ($this->field($query, 'email_pending') === '1' ? $successMessages['email_pending'] : null)
        );
    }

    public function update(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        $data = $this->app->request()->data->getData();
        $values = [
            'full_name' => $this->field($data, 'full_name'),
            'email' => $user['email'],
        ];
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->renderPage(
                $user,
                $values,
                [],
                [],
                'La session du formulaire a expiré. Réessayez.',
                null,
                null
            );
            return;
        }

        $errors = [];
        if (strlen($values['full_name']) < 2 || strlen($values['full_name']) > 120) {
            $errors['full_name'] = 'Saisissez un nom de 2 à 120 caractères.';
        }
        if (strlen($values['email']) > 254
            || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false
        ) {
            $errors['email'] = 'Saisissez une adresse e-mail valide (254 caractères maximum).';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderPage($user, $values, $errors, [], null, null, null);
            return;
        }

        $result = $this->auth->updateProfile($user['id'], $values['full_name'], $values['email']);
        if ($result === 'email_exists') {
            $this->app->response()->status(422);
            $this->renderPage(
                $user,
                $values,
                ['email' => 'Cette adresse e-mail est déjà utilisée.'],
                [],
                null,
                null,
                null
            );
            return;
        }
        if ($result === 'not_found') {
            $this->renderNotFound();
            return;
        }

        $this->app->redirect('/profile?success=profile');
    }

    public function changePassword(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        $data = $this->app->request()->data->getData();
        if (!$this->csrf->isValid($this->field($data, 'csrf_token', false))) {
            $this->app->response()->status(403);
            $this->renderPage(
                $user,
                ['full_name' => $user['full_name'], 'email' => $user['email']],
                [],
                [],
                null,
                'La session du formulaire a expiré. Réessayez.',
                null
            );
            return;
        }

        $currentPassword = $this->field($data, 'current_password', false);
        $newPassword = $this->field($data, 'new_password', false);
        $passwordConfirmation = $this->field($data, 'password_confirmation', false);
        if (strlen($newPassword) < 12 || strlen($newPassword) > 72) {
            $this->app->response()->status(422);
            $this->renderPage(
                $user,
                ['full_name' => $user['full_name'], 'email' => $user['email']],
                [],
                ['new_password' => 'Le nouveau mot de passe doit contenir entre 12 et 72 caractères.'],
                null,
                null,
                null
            );
            return;
        }
        if ($newPassword !== $passwordConfirmation) {
            $this->app->response()->status(422);
            $this->renderPage(
                $user,
                ['full_name' => $user['full_name'], 'email' => $user['email']],
                [],
                ['password_confirmation' => 'La confirmation du nouveau mot de passe ne correspond pas.'],
                null,
                null,
                null
            );
            return;
        }

        $result = $this->auth->changePassword($user['id'], $currentPassword, $newPassword);
        if ($result === 'invalid_current_password') {
            $this->app->response()->status(422);
            $this->renderPage(
                $user,
                ['full_name' => $user['full_name'], 'email' => $user['email']],
                [],
                ['current_password' => 'Le mot de passe actuel est incorrect.'],
                null,
                null,
                null
            );
            return;
        }
        if ($result === 'not_found') {
            $this->renderNotFound();
            return;
        }

        $this->csrf->rotate();
        $this->app->redirect('/profile?success=password');
    }

    /**
     * @return array{id:int,full_name:string,email:string,role:string}|null
     */
    private function currentUser(): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(403, 'Accès interdit.', false);
        }

        return $user;
    }

    /**
     * @param array{id:int,full_name:string,email:string,role:string} $user
     * @param array{full_name:string,email:string} $values
     * @param array<string,string> $errors
     * @param array<string,string> $passwordErrors
     */
    private function renderPage(
        array $user,
        array $values,
        array $errors,
        array $passwordErrors,
        ?string $formError,
        ?string $passwordFormError,
        ?string $success
    ): void {
        $this->app->render('profile/index', [
            'user' => $user,
            'values' => $values,
            'errors' => $errors,
            'passwordErrors' => $passwordErrors,
            'formError' => $formError,
            'passwordFormError' => $passwordFormError,
            'success' => $success,
            'csrfToken' => $this->csrf->get(),
            'emailStatus' => $this->auth->emailStatus($user['id']),
        ]);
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

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/404');
    }
}
