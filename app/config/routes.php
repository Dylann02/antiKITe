<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AuthController;
use App\Controller\AdminController;
use App\Controller\CatalogueController;
use App\Controller\GestionnaireController;
use App\Controller\PanierController;
use App\Controller\ProfileController;
use App\Api\Reponse;
use App\Middleware\AdminAccessMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\PanierAccessMiddleware;
use App\Middleware\UserAccessMiddleware;
use App\Middleware\ManagerAccessMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/', [AuthController::class, 'showLogin']);
        $router->get('/login', [AuthController::class, 'showLogin']);
        $router->get('/inscription', [AuthController::class, 'showRegistration']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->post('/inscription', [AuthController::class, 'register']);
        $router->post('/logout', [AuthController::class, 'logout']);

        $router->group('/catalogue', function (Router $router) {
            $router->get('', [CatalogueController::class, 'index']);
            $router->get('/produit', [CatalogueController::class, 'showProduct']);
        }, [AuthMiddleware::class]);

        $router->group('/panier', function (Router $router) {
            $router->get('', [PanierController::class, 'index']);
            $router->post('/ajouter', [PanierController::class, 'ajouterProduit']);
            $router->post('/quantite', [PanierController::class, 'modifierQuantite']);
            $router->post('/retirer', [PanierController::class, 'retirerProduit']);
            $router->post('/adresse', [PanierController::class, 'saveAddress']);
            $router->post('/commander', [PanierController::class, 'passerCommande']);
        }, [PanierAccessMiddleware::class]);

        $router->group('/profil', function (Router $router) {
            $router->get('', [ProfileController::class, 'show']);
            $router->get('/modifier', [ProfileController::class, 'edit']);
            $router->post('/modifier', [ProfileController::class, 'update']);
        }, [UserAccessMiddleware::class]);

        $router->group('/gestionnaire', function (Router $router) {
            $router->get('', [GestionnaireController::class, 'index']);
            $router->post('/produits', [GestionnaireController::class, 'createProduct']);
            $router->post('/produits/modifier', [GestionnaireController::class, 'updateProduct']);
            $router->post('/produits/supprimer', [GestionnaireController::class, 'deleteProduct']);
            $router->post('/commandes/valider', [GestionnaireController::class, 'validateOrder']);
            $router->post('/commandes/expedier', [GestionnaireController::class, 'shipOrder']);
        }, [ManagerAccessMiddleware::class]);

        $router->group('/admin', function (Router $router) {
            $router->get('', [AdminController::class, 'index']);
            $router->get('/journal', [AdminController::class, 'journal']);
            $router->get('/commande', [AdminController::class, 'orderDetails']);
            $router->post('/utilisateurs/role', [AdminController::class, 'changeUserRole']);
            $router->post('/produits/supprimer-definitivement', [AdminController::class, 'deleteProductPermanently']);
        }, [AdminAccessMiddleware::class]);

        require dirname(__DIR__) . '/Api/routes.php';
    }
}, [SecurityHeadersMiddleware::class]);

$app->map('notFound', function () use ($app): void {
    $url = (string) $app->request()->url;
    if (preg_match('#^/api(?:/|$)#', $url) === 1) {
        Reponse::introuvable($app, 'Route introuvable.');
        return;
    }

    $app->_notFound();
});
