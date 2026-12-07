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
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    // Login and private demo routes require the database.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/login', [AuthController::class, 'showLogin']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->post('/logout', [AuthController::class, 'logout']);

        $router->group('', function (Router $router) {
            $router->get('/posts', [PostController::class, 'index']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

            $router->group('/api', function (Router $router) {
                $router->get('/posts', [PostController::class, 'apiIndex']);
                $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
            });
        }, [AuthMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
