<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\ProduitModel;

class CatalogueController extends BaseController
{
    public function index(): void
    {
        $successMessage = $this->session->get('catalogue_flash');
        if (is_string($successMessage)) {
            $this->session->delete('catalogue_flash');
        }

        $this->renderPage('shop/catalogue', 'catalogue', [
            'products' => (new ProduitModel($this->db))->activeForCatalogue(),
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
