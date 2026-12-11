<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AdminDashboardModel;
use App\Model\AuditLogModel;
use App\Model\CommandeModel;
use App\Model\OrderStatusHistoryModel;
use App\Model\ProduitModel;
use App\Model\RoleModel;
use App\Model\UserModel;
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
                'users' => (new UserModel($this->db))->findAll(),
                'roles' => (new RoleModel($this->db))->findAll(),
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
            $deleted = (new ProduitModel($this->db))->hardDelete((int) $productId, $adminId);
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

    public function changeUserRole(): void
    {
        $adminId = $this->requireUserId();
        if ($adminId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $data = $this->app->request()->data;
        $targetUserId = filter_var(
            $data->user_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $roleId = filter_var(
            $data->role_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($targetUserId === false || $targetUserId === null || $roleId === false || $roleId === null) {
            $this->app->halt(400, 'Identifiant d’utilisateur ou de rôle invalide.');
            return;
        }
        if ((int) $targetUserId === $adminId) {
            $this->session->set('admin_error', 'Vous ne pouvez pas modifier votre propre rôle.');
            $this->app->redirect($this->config->baseUrl() . 'admin');
            return;
        }

        $users = new UserModel($this->db);
        if ($users->findById((int) $targetUserId) === false
            || (new RoleModel($this->db))->findById((int) $roleId) === false
        ) {
            $this->app->halt(404, 'Utilisateur ou rôle introuvable.');
            return;
        }

        if ($users->changeRole((int) $targetUserId, (int) $roleId, $adminId)) {
            $this->session->set('admin_flash', 'Le rôle de l’utilisateur a été modifié.');
        } else {
            $this->session->set('admin_flash', 'Le rôle de l’utilisateur est déjà à jour.');
        }
        $this->app->redirect($this->config->baseUrl() . 'admin');
    }

    public function journal(): void
    {
        $request = $this->app->request()->query;
        $actions = [
            AuditLogModel::ACTION_FAILED_LOGIN => 'Connexion échouée',
            AuditLogModel::ACTION_PRODUCT_DELETED => 'Produit supprimé',
            AuditLogModel::ACTION_PRODUCT_ARCHIVED => 'Produit archivé',
            AuditLogModel::ACTION_ROLE_CHANGED => 'Rôle modifié',
        ];
        $action = $this->requestString($request->action ?? null);
        if ($action === '') {
            $action = null;
        } elseif (!array_key_exists($action, $actions)) {
            $this->app->halt(400, 'Filtre d’action invalide.');
            return;
        }

        $userFilter = $this->requestString($request->user_id ?? null);
        $userId = null;
        if ($userFilter !== '') {
            $validatedUserId = filter_var(
                $userFilter,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            if ($validatedUserId === false) {
                $this->app->halt(400, 'Filtre utilisateur invalide.');
                return;
            }
            $userId = (int) $validatedUserId;
        }

        $fromDate = $this->requestString($request->from ?? null);
        $toDate = $this->requestString($request->to ?? null);
        if (
            ($fromDate !== '' && !$this->isValidDate($fromDate))
            || ($toDate !== '' && !$this->isValidDate($toDate))
            || ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate)
        ) {
            $this->app->halt(400, 'Période de dates invalide.');
            return;
        }

        $pageFilter = $this->requestString($request->page ?? null);
        $page = $pageFilter === '' ? 1 : filter_var(
            $pageFilter,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($page === false) {
            $this->app->halt(400, 'Numéro de page invalide.');
            return;
        }

        $result = (new AuditLogModel($this->db))->findPage(
            $action,
            $userId,
            $fromDate !== '' ? $fromDate : null,
            $toDate !== '' ? $toDate : null,
            (int) $page,
            20
        );
        $this->renderPage('shop/admin-journal', 'journal', array_merge($result, [
            'actions' => $actions,
            'users' => (new UserModel($this->db))->findAll(),
            'filters' => [
                'action' => $action ?? '',
                'userId' => $userId,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
            ],
        ]));
    }

    public function orderDetails(): void
    {
        $orderId = filter_var(
            $this->app->request()->query->id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($orderId === false || $orderId === null) {
            $this->app->halt(400, 'Identifiant de commande invalide.');
            return;
        }

        $orders = new CommandeModel($this->db);
        $order = $orders->findByIdForAdmin((int) $orderId);
        if ($order === null) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->renderPage('shop/admin-order', 'admin-order', [
            'order' => $order,
            'statusHistory' => (new OrderStatusHistoryModel($this->db))->findAllByOrder((int) $orderId),
        ]);
    }

    private function isValidDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value;
    }
}
