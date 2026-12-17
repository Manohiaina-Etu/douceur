<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\User;
use App\Utils\AuthService;
use App\Utils\CsrfToken;
use App\Utils\UserRoleService;
use flight\database\SimplePdo;
use flight\Engine;

class AccessController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var CsrfToken */
    private $csrf;

    /** @var User */
    private $users;

    /** @var UserRoleService */
    private $userRoles;

    public function __construct(
        Engine $app,
        AuthService $auth,
        CsrfToken $csrf,
        SimplePdo $db,
        UserRoleService $userRoles
    ) {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->users = new User($db);
        $this->userRoles = $userRoles;
    }

    public function dashboard(): void
    {
        $this->renderArea('Tableau de bord', 'Accès réservé aux comptes connectés.');
    }

    public function management(): void
    {
        $this->renderArea('Espace gestionnaire', 'Accès réservé aux gestionnaires et administrateurs.');
    }

    public function administration(): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(403, 'Accès interdit.', false);
            return;
        }

        $query = $this->app->request()->query->getData();
        $successMessages = [
            'role_changed' => 'Le rôle a été modifié et journalisé.',
            'role_unchanged' => 'Cet utilisateur possède déjà ce rôle.',
        ];
        $successKey = isset($query['success']) && is_string($query['success']) ? $query['success'] : '';
        $this->renderAdministration($user, $successMessages[$successKey] ?? null, null);
    }

    /** @param string|int $id */
    public function updateRole($id): void
    {
        $data = $this->app->request()->data->getData();
        $csrfToken = isset($data['csrf_token']) && is_string($data['csrf_token'])
            ? $data['csrf_token']
            : '';
        if (!$this->csrf->isValid($csrfToken)) {
            $this->app->halt(403, 'Requête refusée.', false);
            return;
        }

        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(403, 'Accès interdit.', false);
            return;
        }

        $role = isset($data['role']) && is_string($data['role']) ? $data['role'] : '';
        if (!in_array($role, ['visitor', 'user', 'manager', 'admin'], true)) {
            $this->app->response()->status(422);
            $this->renderAdministration($user, null, 'Le rôle sélectionné est invalide.');
            return;
        }

        $result = $this->userRoles->changeRole((int) $user['id'], (int) $id, $role);
        if ($result === 'changed' || $result === 'unchanged') {
            $this->app->redirect('/admin?success=role_' . $result);
            return;
        }
        if ($result === 'not_found') {
            $this->app->halt(404, 'Utilisateur introuvable.', false);
            return;
        }

        $errors = [
            'self_change' => 'Vous ne pouvez pas modifier votre propre rôle.',
            'last_admin' => 'Le dernier administrateur actif ne peut pas être rétrogradé.',
        ];
        $this->app->response()->status(422);
        $this->renderAdministration($user, null, $errors[$result] ?? 'Impossible de modifier ce rôle.');
    }

    private function renderArea(string $title, string $description): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->halt(403, 'Accès interdit.', false);
            return;
        }

        $this->app->render('access/index', [
            'title' => $title,
            'description' => $description,
            'user' => $user,
            'csrfToken' => $this->csrf->get(),
            'role' => $user['role'],
        ]);
    }

    /**
     * @param array<string,mixed> $user
     */
    private function renderAdministration(array $user, ?string $success, ?string $error): void
    {
        $this->app->render('access/admin', [
            'user' => $user,
            'users' => $this->users->allForAdministration(),
            'csrfToken' => $this->csrf->get(),
            'success' => $success,
            'error' => $error,
        ]);
    }
}
