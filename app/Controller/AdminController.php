<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AdminDashboardModel;
use App\Model\ProduitModel;
use DomainException;

class AdminController extends BaseController
{
    public function index(): void
    {
        $successMessage = $this->session->get('admin_flash');
        if (is_string($successMessage)) {
            $this->session->delete('admin_flash');
        }
        $errorMessage = $this->session->get('admin_error');
        if (is_string($errorMessage)) {
            $this->session->delete('admin_error');
        }

        $this->renderPage(
            'shop/admin',
            'admin',
            array_merge((new AdminDashboardModel($this->db))->getOverview(), [
                'products' => (new ProduitModel($this->db))->findAllForAdmin(),
                'successMessage' => is_string($successMessage) ? $successMessage : null,
                'errorMessage' => is_string($errorMessage) ? $errorMessage : null,
            ])
        );
    }

    public function deleteProductPermanently(): void
    {
        $adminId = $this->requireUserId();
        if ($adminId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant de produit invalide.');
            return;
        }

        try {
            $deleted = (new ProduitModel($this->db))->hardDelete((int) $productId);
        } catch (DomainException $e) {
            $this->session->set('admin_error', $e->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'admin');
            return;
        }

        if (!$deleted) {
            $this->app->halt(404, 'Produit introuvable.');
            return;
        }

        $this->session->set('admin_flash', 'Le produit a été supprimé définitivement.');
        $this->app->redirect($this->config->baseUrl() . 'admin');
    }
}
