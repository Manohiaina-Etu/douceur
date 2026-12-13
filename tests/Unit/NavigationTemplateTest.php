<?php

declare(strict_types=1);

namespace Tests\Unit;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use PHPUnit\Framework\TestCase;

class NavigationTemplateTest extends TestCase
{
    public function testAnonymousNavigationOffersSignInAndRegistration(): void
    {
        $html = $this->render('welcome.twig', null);

        $this->assertStringContainsString('Connexion', $html);
        $this->assertStringContainsString('Créer un compte', $html);
        $this->assertStringNotContainsString('Déconnexion', $html);
    }

    public function testConnectedNavigationShowsRoleMenusAndLogout(): void
    {
        $html = $this->render('access/index.twig', [
            'id' => 7,
            'full_name' => 'Utilisateur test',
            'email' => 'test@example.com',
            'role' => 'manager',
        ]);

        $this->assertStringContainsString('Tableau de bord', $html);
        $this->assertStringContainsString('Nouveau produit', $html);
        $this->assertStringContainsString('Clients archivés', $html);
        $this->assertStringContainsString('Déconnexion', $html);
        $this->assertStringNotContainsString('href="http://localhost/login"', $html);
        $this->assertStringNotContainsString('Consulter les produits', $html);
    }

    public function testNotFoundTemplateUsesSharedNavigationAndErrorPage(): void
    {
        $html = $this->render('errors/404.twig', null);

        $this->assertStringContainsString('Erreur 404', $html);
        $this->assertStringContainsString('Cette page n’existe pas', $html);
        $this->assertStringContainsString('Retour à l’accueil', $html);
    }

    /**
     * @param array{id:int,full_name:string,email:string,role:string}|null $user
     */
    private function render(string $template, ?array $user): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $twig->addGlobal('base_url', 'http://localhost/');
        $twig->addGlobal('csp_nonce', 'test-nonce');
        $twig->addGlobal('auth_user', $user);
        $twig->addGlobal('csrf_token', 'test-csrf-token');

        return $twig->render($template, [
            'message' => 'Bienvenue chez Douceur.',
            'env' => 'testing',
            'debug' => false,
            'title' => 'Tableau de bord',
            'description' => 'Description du tableau de bord.',
            'user' => $user,
            'role' => $user['role'] ?? '',
            'csrfToken' => 'test-csrf-token',
        ]);
    }
}
