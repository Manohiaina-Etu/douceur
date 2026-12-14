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
        $this->assertStringNotContainsString('Compte', $html);
    }

    public function testConnectedNavigationShowsRoleMenusAndAccountSubmenu(): void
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
        $this->assertStringContainsString('<summary>Compte</summary>', $html);
        $this->assertStringContainsString('href="http://localhost/profile">Profil</a>', $html);
        $this->assertStringContainsString('action="http://localhost/logout"', $html);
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

    public function testPostFormsDisableSubmitControlsAfterSubmission(): void
    {
        $html = $this->render('welcome.twig', null);

        $this->assertStringContainsString("form.dataset.submitting = 'true'", $html);
        $this->assertStringContainsString('button.disabled = true', $html);
        $this->assertStringContainsString('Traitement en cours…', $html);
        $this->assertStringContainsString("button.setAttribute('aria-busy', 'true')", $html);
    }

    public function testBreadcrumbsLinkParentsAndMarkCurrentPage(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $twig->addGlobal('base_url', 'http://localhost/');

        $html = $twig->render('_breadcrumbs.twig', [
            'breadcrumbs' => [
                ['label' => 'Produits', 'path' => 'products?search=tarte'],
                ['label' => 'Tarte du jour'],
            ],
        ]);

        $this->assertStringContainsString('aria-label="Fil d’Ariane"', $html);
        $this->assertStringContainsString('href="http://localhost/products?search=tarte"', $html);
        $this->assertStringContainsString('<span aria-current="page">Tarte du jour</span>', $html);
    }

    public function testRegistrationShowsFieldErrorAndKeepsNonSensitiveValues(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $twig->addGlobal('base_url', 'http://localhost/');
        $twig->addGlobal('csp_nonce', 'test-nonce');
        $twig->addGlobal('auth_user', null);
        $twig->addGlobal('csrf_token', 'test-csrf-token');

        $html = $twig->render('auth/register.twig', [
            'csrfToken' => 'test-csrf-token',
            'errors' => ['email' => 'Adresse e-mail invalide.'],
            'formError' => null,
            'values' => ['full_name' => 'Mina Test', 'email' => 'invalid-email'],
        ]);

        $this->assertStringContainsString('value="Mina Test"', $html);
        $this->assertStringContainsString('value="invalid-email"', $html);
        $this->assertStringContainsString('aria-describedby="email_error"', $html);
        $this->assertStringContainsString('id="email_error"', $html);
    }

    public function testOrderTemplateAssociatesLineErrorsWithTheirControls(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $twig->addGlobal('base_url', 'http://localhost/');
        $twig->addGlobal('csp_nonce', 'test-nonce');
        $twig->addGlobal('auth_user', null);
        $twig->addGlobal('csrf_token', 'test-csrf-token');

        $html = $twig->render('orders/form.twig', [
            'title' => 'Nouvelle commande',
            'formError' => null,
            'errors' => ['quantity_0' => 'Saisissez une quantité valide.'],
            'action' => '/orders',
            'csrfToken' => 'test-csrf-token',
            'customers' => [['id' => 1, 'full_name' => 'Mina Test', 'phone' => null]],
            'products' => [['id' => 1, 'name' => 'Tarte', 'unit_price' => 1000]],
            'values' => [
                'customer_id' => '1',
                'order_type' => 'boutique',
                'pickup_date' => '2026-12-15T10:00',
                'notes' => '',
                'lines' => [['product_id' => '1', 'quantity' => '0']],
            ],
        ]);

        $this->assertStringContainsString('aria-describedby="quantity_error_0"', $html);
        $this->assertStringContainsString('id="quantity_error_0"', $html);
        $this->assertStringContainsString('Saisissez une quantité valide.', $html);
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
