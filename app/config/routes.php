<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\PostController;
use App\Controller\AuthController;
use App\Controller\EmailChangeController;
use App\Controller\AccessController;
use App\Controller\CustomerController;
use App\Controller\CategoryController;
use App\Controller\ProductController;
use App\Controller\OrderController;
use App\Controller\ProfileController;
use App\Controller\DashboardController;
use App\Controller\AuditLogController;
use App\Middleware\AuthenticatedMiddleware;
use App\Middleware\ManagerRoleMiddleware;
use App\Middleware\AdminRoleMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$app->map('notFound', function () use ($app): void {
    $app->response()->status(404);
    $app->render('errors/404');
});

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/register', [AuthController::class, 'showRegister']);
        $router->post('/register', [AuthController::class, 'register']);
        $router->get('/login', [AuthController::class, 'showLogin']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->get('/forgot_password', [AuthController::class, 'showForgotPassword']);
        $router->post('/forgot_password', [AuthController::class, 'requestPasswordReset']);
        $router->get('/reset_password', [AuthController::class, 'showResetPassword']);
        $router->post('/reset_password', [AuthController::class, 'resetPassword']);
        $router->get('/verify-email', [AuthController::class, 'verifyEmail']);
        $router->get('/verify-email/resend', [AuthController::class, 'showResendVerification']);
        $router->post('/verify-email/resend', [AuthController::class, 'resendVerification']);
        $router->post('/profile/email', [EmailChangeController::class, 'request'])
            ->addMiddleware(AuthenticatedMiddleware::class);

        $router->post('/logout', [AuthController::class, 'logout'])
            ->addMiddleware(AuthenticatedMiddleware::class);

        $router->get('/dashboard', [DashboardController::class, 'index'])
            ->addMiddleware(AuthenticatedMiddleware::class);
        $router->get('/profile', [ProfileController::class, 'show'])
            ->addMiddleware(AuthenticatedMiddleware::class);
        $router->post('/profile', [ProfileController::class, 'update'])
            ->addMiddleware(AuthenticatedMiddleware::class);
        $router->post('/profile/password', [ProfileController::class, 'changePassword'])
            ->addMiddleware(AuthenticatedMiddleware::class);
        $router->get('/management', [AccessController::class, 'management'])
            ->addMiddleware([
                AuthenticatedMiddleware::class,
                ManagerRoleMiddleware::class,
            ]);
        $router->get('/admin', [AccessController::class, 'administration'])
            ->addMiddleware([
                AuthenticatedMiddleware::class,
                AdminRoleMiddleware::class,
            ]);
        $router->post('/admin/users/@id:[0-9]+/role', [AccessController::class, 'updateRole'])
            ->addMiddleware([
                AuthenticatedMiddleware::class,
                AdminRoleMiddleware::class,
            ]);
        $router->get('/admin/journal', [AuditLogController::class, 'index'])
            ->addMiddleware([
                AuthenticatedMiddleware::class,
                AdminRoleMiddleware::class,
            ]);

        $router->group('/customers', function (Router $router) {
            $router->get('', [CustomerController::class, 'index']);
            $router->get('/trash', [CustomerController::class, 'trash'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/new', [CustomerController::class, 'createForm']);
            $router->post('', [CustomerController::class, 'create']);
            $router->post('/@id:[0-9]+/restore', [CustomerController::class, 'restore'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/@id:[0-9]+/purge', [CustomerController::class, 'confirmPurge'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->post('/@id:[0-9]+/purge', [CustomerController::class, 'permanentlyDelete'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->get('/@id:[0-9]+', [CustomerController::class, 'show']);
            $router->get('/@id:[0-9]+/edit', [CustomerController::class, 'editForm']);
            $router->post('/@id:[0-9]+/update', [CustomerController::class, 'update']);

            $router->get('/@id:[0-9]+/delete', [CustomerController::class, 'confirmDelete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/delete', [CustomerController::class, 'delete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
        }, [AuthenticatedMiddleware::class]);

        $router->group('/categories', function (Router $router) {
            $router->get('', [CategoryController::class, 'index']);
            $router->get('/trash', [CategoryController::class, 'trash'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/new', [CategoryController::class, 'createForm'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('', [CategoryController::class, 'create'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/restore', [CategoryController::class, 'restore'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/@id:[0-9]+/purge', [CategoryController::class, 'confirmPurge'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->post('/@id:[0-9]+/purge', [CategoryController::class, 'permanentlyDelete'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->get('/@id:[0-9]+/delete', [CategoryController::class, 'confirmDelete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/delete', [CategoryController::class, 'delete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/@id:[0-9]+/edit', [CategoryController::class, 'editForm'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/update', [CategoryController::class, 'update'])
                ->addMiddleware(ManagerRoleMiddleware::class);
        }, [AuthenticatedMiddleware::class]);

        $router->group('/products', function (Router $router) {
            $router->get('', [ProductController::class, 'index']);
            $router->get('/trash', [ProductController::class, 'trash'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/new', [ProductController::class, 'createForm'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('', [ProductController::class, 'create'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/restore', [ProductController::class, 'restore'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/@id:[0-9]+/purge', [ProductController::class, 'confirmPurge'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->post('/@id:[0-9]+/purge', [ProductController::class, 'permanentlyDelete'])
                ->addMiddleware(AdminRoleMiddleware::class);
            $router->get('/@id:[0-9]+/delete', [ProductController::class, 'confirmDelete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/delete', [ProductController::class, 'delete'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->get('/@id:[0-9]+', [ProductController::class, 'show']);
            $router->get('/@id:[0-9]+/edit', [ProductController::class, 'editForm'])
                ->addMiddleware(ManagerRoleMiddleware::class);
            $router->post('/@id:[0-9]+/update', [ProductController::class, 'update'])
                ->addMiddleware(ManagerRoleMiddleware::class);
        }, [AuthenticatedMiddleware::class]);

        $router->group('/orders', function (Router $router) {
            $router->get('', [OrderController::class, 'index']);
            $router->get('/new', [OrderController::class, 'createForm']);
            $router->post('', [OrderController::class, 'create']);
            $router->get('/@id:[0-9]+', [OrderController::class, 'show']);
            $router->get('/@id:[0-9]+/edit', [OrderController::class, 'editForm']);
            $router->post('/@id:[0-9]+/update', [OrderController::class, 'update']);
            $router->post('/@id:[0-9]+/status', [OrderController::class, 'status']);
        }, [AuthenticatedMiddleware::class]);

        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }

    $router->get('/hello/@name', function(string $name) {
        echo '<h1>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ' !</h1>';
    });

}, [SecurityHeadersMiddleware::class]);
