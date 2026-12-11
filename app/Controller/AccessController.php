<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuthService;
use App\Utils\CsrfToken;
use flight\Engine;

class AccessController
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
        $this->renderArea('Administration', 'Accès réservé aux administrateurs.');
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
}
