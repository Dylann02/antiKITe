<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AuthController;
use App\Controller\ShopPagesController;
use App\Middleware\AdminAccessMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\BasketAccessMiddleware;
use App\Middleware\ManagerAccessMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/', [AuthController::class, 'showLogin']);
        $router->get('/login', [AuthController::class, 'showLogin']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->post('/logout', [AuthController::class, 'logout']);

        $router->group('/catalogue', function (Router $router) {
            $router->get('', [ShopPagesController::class, 'catalogue']);
        }, [AuthMiddleware::class]);

        $router->group('/panier', function (Router $router) {
            $router->get('', [ShopPagesController::class, 'basket']);
            $router->post('/ajouter', [ShopPagesController::class, 'addToBasket']);
            $router->post('/quantite', [ShopPagesController::class, 'updateBasketQuantity']);
            $router->post('/retirer', [ShopPagesController::class, 'removeFromBasket']);
            $router->post('/adresse', [ShopPagesController::class, 'saveAddress']);
            $router->post('/commander', [ShopPagesController::class, 'placeOrder']);
        }, [BasketAccessMiddleware::class]);

        $router->group('/gestionnaire', function (Router $router) {
            $router->get('', [ShopPagesController::class, 'manager']);
            $router->post('/produits', [ShopPagesController::class, 'createProduct']);
            $router->post('/commandes/valider', [ShopPagesController::class, 'validateOrder']);
            $router->post('/commandes/expedier', [ShopPagesController::class, 'shipOrder']);
        }, [ManagerAccessMiddleware::class]);

        $router->group('/admin', function (Router $router) {
            $router->get('', [ShopPagesController::class, 'admin']);
        }, [AdminAccessMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
