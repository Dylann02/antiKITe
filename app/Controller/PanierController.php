<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AdresseModel;
use App\Model\CommandeModel;
use App\Model\PanierModel;
use DomainException;

class PanierController extends BaseController
{
    public function index(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return;
        }

        $successMessage = $this->session->get('order_flash');
        if (is_string($successMessage)) {
            $this->session->delete('order_flash');
        }
        $addressSuccess = $this->session->get('address_flash');
        if (is_string($addressSuccess)) {
            $this->session->delete('address_flash');
        }
        $addressError = $this->session->get('address_error');
        if (is_string($addressError)) {
            $this->session->delete('address_error');
        }
        $orderError = $this->session->get('order_error');
        if (is_string($orderError)) {
            $this->session->delete('order_error');
        }
        $popupMessage = $this->session->get('panier_popup');
        if (is_string($popupMessage)) {
            $this->session->delete('panier_popup');
        }

        $this->renderPage('shop/panier', 'panier', array_merge(
            (new PanierModel($this->db))->pageDataForUser($userId),
            [
                'successMessage' => is_string($successMessage)
                    ? $successMessage
                    : (is_string($addressSuccess) ? $addressSuccess : null),
                'errorMessage' => is_string($orderError)
                    ? $orderError
                    : (is_string($addressError) ? $addressError : null),
                'popupMessage' => is_string($popupMessage) ? $popupMessage : null,
            ]
        ));
    }

    public function saveAddress(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $data = $this->app->request()->data;
        $street = $this->requestString($data->rue ?? null);
        $postalCode = $this->requestString($data->code_postal ?? null);
        $city = $this->requestString($data->ville ?? null);
        $country = $this->requestString($data->pays ?? null);
        if ($street === '' || $postalCode === '' || $city === '' || $country === '') {
            $this->session->set('address_error', 'Renseignez tous les champs de l’adresse de livraison.');
            $this->app->redirect($this->config->baseUrl() . 'panier');
            return;
        }

        try {
            (new AdresseModel($this->db))->createForUser($userId, $street, $city, $postalCode, $country);
        } catch (DomainException $e) {
            $this->session->set('address_error', $e->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'panier');
            return;
        }

        $this->session->set('address_flash', 'Votre adresse de livraison a été enregistrée.');
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function passerCommande(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        // Même règle de gestion que l’API : la validation du modèle fait foi.
        $authUser = $this->session->get('auth_user');
        $panier = (new PanierModel($this->db))->pageDataForUser($userId);
        $message = CommandeModel::messageValidation([
            'client' => is_array($authUser) && isset($authUser['name']) ? (string) $authUser['name'] : '',
            'montant' => $panier['total'],
            'statut' => CommandeModel::STATUS_PENDING,
            'date_cmd' => date('Y-m-d'),
        ]);
        if ($message !== '') {
            $this->session->set('order_error', 'Commande refusée : ' . $message);
            $this->app->redirect($this->config->baseUrl() . 'panier');
            return;
        }

        try {
            (new CommandeModel($this->db))->placeFromPanier($userId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->session->set('order_flash', 'Votre commande a été envoyée au gestionnaire pour validation.');
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function ajouterProduit(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant d’article invalide.');
            return;
        }

        try {
            (new PanierModel($this->db))->addProduct($userId, (int) $productId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function modifierQuantite(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $quantity = filter_var(
            $this->app->request()->data->quantity ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null || $quantity === false || $quantity === null) {
            $this->app->halt(400, 'Identifiant d’article ou quantité invalide.');
            return;
        }

        try {
            (new PanierModel($this->db))->changeProductQuantity($userId, (int) $productId, (int) $quantity);
        } catch (DomainException $e) {
            $this->session->set('panier_popup', $e->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'panier');
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function retirerProduit(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $productId = filter_var(
            $this->app->request()->data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant d’article invalide.');
            return;
        }

        (new PanierModel($this->db))->removeProduct($userId, (int) $productId);
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }
}
