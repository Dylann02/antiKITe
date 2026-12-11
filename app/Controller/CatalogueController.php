<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\CategorieModel;
use App\Model\ProduitModel;

class CatalogueController extends BaseController
{
    public function index(): void
    {
        $categoryOptions = (new CategorieModel($this->db))->allForSelect();
        $stateOptions = (new ProduitModel($this->db))->statesForCatalogue();
        $requestedCategory = filter_var(
            $this->app->request()->query->categorie ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $categoryId = $requestedCategory !== false && $requestedCategory !== null
            && in_array($requestedCategory, array_column($categoryOptions, 'id'), true)
            ? $requestedCategory
            : null;
        $requestedState = $this->requestString($this->app->request()->query->etat ?? null);
        $state = in_array($requestedState, $stateOptions, true) ? $requestedState : null;

        $successMessage = $this->session->get('catalogue_flash');
        if (is_string($successMessage)) {
            $this->session->delete('catalogue_flash');
        }

        $this->renderPage('shop/catalogue', 'catalogue', [
            'products' => (new ProduitModel($this->db))->activeForCatalogue($categoryId, $state),
            'categoryOptions' => $categoryOptions,
            'stateOptions' => $stateOptions,
            'selectedCategory' => $categoryId,
            'selectedState' => $state,
            'successMessage' => is_string($successMessage) ? $successMessage : null,
        ]);
    }

    public function showProduct(): void
    {
        $productId = filter_var(
            $this->app->request()->query->id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(404, 'Produit introuvable.');
            return;
        }

        $product = (new ProduitModel($this->db))->findActiveById((int) $productId);
        if ($product === null) {
            $this->app->halt(404, 'Produit introuvable.');
            return;
        }

        $this->renderPage('shop/product-detail', 'catalogue', ['product' => $product]);
    }
}
