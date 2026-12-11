<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\ProduitModel;

class CatalogueController extends BaseController
{
    public function index(): void
    {
        $this->renderPage('shop/catalogue', 'catalogue', [
            'products' => (new ProduitModel($this->db))->activeForCatalogue(),
        ]);
    }
}
