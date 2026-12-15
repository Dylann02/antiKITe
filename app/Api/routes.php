<?php

/**
 * API routes loaded from app/config/routes.php when the database is enabled.
 *
 * @var \flight\net\Router $router
 */

use App\Api\DeprecationMiddleware;
use App\Api\V1\CommandeControllerV1;
use flight\net\Router;

$router->group('/api/v1', function (Router $router) {
    $router->get('/commandes', [CommandeControllerV1::class, 'lister']);
    $router->get('/commandes/@id', [CommandeControllerV1::class, 'lire']);
    $router->map('* /commandes', [CommandeControllerV1::class, 'methodeNonAutorisee']);
    $router->map('* /commandes/@id', [CommandeControllerV1::class, 'methodeNonAutorisee']);
}, [DeprecationMiddleware::class]);
