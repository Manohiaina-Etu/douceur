<?php

declare(strict_types=1);

use App\api\v1\CommandeControllerV1;
use App\Middleware\AuthenticatedMiddleware;
use flight\net\Router;

/** @var Router $router */
$router->group('/api/v1', function (Router $router): void {
    $router->get('/orders', [CommandeControllerV1::class, 'lister']);
    $router->get('/orders/@id:[0-9]+', [CommandeControllerV1::class, 'lire']);
    $router->post('/orders', [CommandeControllerV1::class, 'creer']);
    $router->put('/orders/@id:[0-9]+', [CommandeControllerV1::class, 'modifier']);
    $router->delete('/orders/@id:[0-9]+', [CommandeControllerV1::class, 'supprimer']);
}, [AuthenticatedMiddleware::class]);