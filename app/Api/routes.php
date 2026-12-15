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
    $router->post('/commandes', [CommandeControllerV1::class, 'creer']);
    $router->get('/commandes/@id', [CommandeControllerV1::class, 'lire']);
    $router->put('/commandes/@id', [CommandeControllerV1::class, 'modifier']);
    $router->delete('/commandes/@id', [CommandeControllerV1::class, 'supprimer']);
    $router->map('* /commandes', [CommandeControllerV1::class, 'methodeNonAutorisee']);
    $router->map('* /commandes/@id', [CommandeControllerV1::class, 'methodeNonAutoriseeDetail']);
}, [DeprecationMiddleware::class]);
