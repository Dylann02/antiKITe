<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\CategorieModel;
use App\Model\CommandeModel;
use App\Model\ProduitModel;
use DomainException;
use flight\net\UploadedFile;

class GestionnaireController extends BaseController
{
    public function index(): void
    {
        $successMessage = $this->session->get('manager_flash');
        if (is_string($successMessage)) {
            $this->session->delete('manager_flash');
        }

        $editingProductId = filter_var(
            $this->app->request()->query->modifier ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $productForm = [];
        $errorMessage = null;
        if ($editingProductId !== false && $editingProductId !== null) {
            $product = (new ProduitModel($this->db))->findForManager((int) $editingProductId);
            if ($product === false) {
                $editingProductId = null;
                $errorMessage = 'Ce produit est introuvable ou n’est plus actif.';
            } else {
                $productForm = [
                    'nom' => (string) $product['nom'],
                    'categorie_id' => (string) $product['categorie_id'],
                    'epoque' => (string) ($product['epoque'] ?? ''),
                    'etat' => (string) ($product['etat'] ?? ''),
                    'prix' => (string) $product['prix'],
                    'stock' => (string) $product['stock'],
                    'description' => (string) ($product['description'] ?? ''),
                ];
            }
        }

        $this->renderManagerPage(
            is_string($successMessage) ? $successMessage : null,
            $errorMessage,
            $productForm,
            $editingProductId === false ? null : $editingProductId
        );
    }

    public function createProduct(): void
    {
        $managerId = $this->requireUserId();
        if ($managerId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $data = $this->app->request()->data;
        $formData = [
            'nom' => $this->requestString($data->nom ?? null),
            'categorie_id' => $this->requestString($data->categorie_id ?? null),
            'epoque' => $this->requestString($data->epoque ?? null),
            'etat' => $this->requestString($data->etat ?? null),
            'prix' => $this->requestString($data->prix ?? null),
            'stock' => $this->requestString($data->stock ?? null),
            'description' => $this->requestString($data->description ?? null),
        ];
        $categoryId = filter_var(
            $formData['categorie_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $price = filter_var($formData['prix'], FILTER_VALIDATE_FLOAT);
        $stock = filter_var(
            $formData['stock'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        if (
            $formData['nom'] === ''
            || $categoryId === false
            || $price === false
            || $price <= 0
            || $stock === false
        ) {
            $this->renderManagerPage(
                null,
                'Vérifiez le nom, la catégorie, le prix et le stock du produit.',
                $formData
            );
            return;
        }

        if ((new CategorieModel($this->db))->findById((int) $categoryId) === false) {
            $this->renderManagerPage(null, 'La catégorie sélectionnée est invalide.', $formData);
            return;
        }

        try {
            $imagePath = $this->storeProductImage();
        } catch (DomainException $e) {
            $this->renderManagerPage(null, $e->getMessage(), $formData);
            return;
        } catch (\RuntimeException $e) {
            $this->renderManagerPage(null, 'Impossible d’enregistrer l’image. Réessayez.', $formData);
            return;
        }

        (new ProduitModel($this->db))->createForManager(
            $formData['nom'],
            (int) $categoryId,
            $formData['epoque'] !== '' ? $formData['epoque'] : null,
            $formData['etat'] !== '' ? $formData['etat'] : null,
            (float) $price,
            (int) $stock,
            $formData['description'] !== '' ? $formData['description'] : null,
            $managerId,
            $imagePath
        );

        $this->session->set('manager_flash', 'L’antiquité a été ajoutée à l’inventaire.');
        $this->app->redirect($this->config->baseUrl() . 'gestionnaire');
    }

    public function updateProduct(): void
    {
        if ($this->requireUserId() === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $data = $this->app->request()->data;
        $productId = filter_var(
            $data->product_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($productId === false || $productId === null) {
            $this->app->halt(400, 'Identifiant de produit invalide.');
            return;
        }

        $formData = [
            'nom' => $this->requestString($data->nom ?? null),
            'categorie_id' => $this->requestString($data->categorie_id ?? null),
            'epoque' => $this->requestString($data->epoque ?? null),
            'etat' => $this->requestString($data->etat ?? null),
            'prix' => $this->requestString($data->prix ?? null),
            'stock' => $this->requestString($data->stock ?? null),
            'description' => $this->requestString($data->description ?? null),
        ];
        $categoryId = filter_var(
            $formData['categorie_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $price = filter_var($formData['prix'], FILTER_VALIDATE_FLOAT);
        $stock = filter_var(
            $formData['stock'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        if (
            $formData['nom'] === ''
            || $categoryId === false
            || $price === false
            || $price <= 0
            || $stock === false
        ) {
            $this->renderManagerPage(null, 'Vérifiez le nom, la catégorie, le prix et le stock du produit.', $formData, (int) $productId);
            return;
        }
        if ((new CategorieModel($this->db))->findById((int) $categoryId) === false) {
            $this->renderManagerPage(null, 'La catégorie sélectionnée est invalide.', $formData, (int) $productId);
            return;
        }
        if ((new ProduitModel($this->db))->findForManager((int) $productId) === false) {
            $this->app->halt(404, 'Produit introuvable.');
            return;
        }

        try {
            $imagePath = $this->storeProductImage();
        } catch (DomainException $e) {
            $this->renderManagerPage(null, $e->getMessage(), $formData, (int) $productId);
            return;
        } catch (\RuntimeException $e) {
            $this->renderManagerPage(null, 'Impossible d’enregistrer l’image. Réessayez.', $formData, (int) $productId);
            return;
        }

        (new ProduitModel($this->db))->updateForManager(
            (int) $productId,
            $formData['nom'],
            (int) $categoryId,
            $formData['epoque'] !== '' ? $formData['epoque'] : null,
            $formData['etat'] !== '' ? $formData['etat'] : null,
            (float) $price,
            (int) $stock,
            $formData['description'] !== '' ? $formData['description'] : null,
            $imagePath
        );

        $this->session->set('catalogue_flash', 'Le produit a été modifié.');
        $this->app->redirect($this->config->baseUrl() . 'catalogue');
    }

    public function deleteProduct(): void
    {
        $managerId = $this->requireUserId();
        if ($managerId === null || !$this->requireValidCsrfToken()) {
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

        $result = (new ProduitModel($this->db))->deleteForManager((int) $productId, $managerId);
        if ($result === false) {
            $this->app->halt(404, 'Produit introuvable.');
            return;
        }

        $this->session->set(
            'catalogue_flash',
            $result === 'deleted'
                ? 'Le produit a été supprimé.'
                : 'Le produit a été retiré du catalogue; son historique de commande est conservé.'
        );
        $this->app->redirect($this->config->baseUrl() . 'catalogue');
    }

    public function validateOrder(): void
    {
        $managerId = $this->requireUserId();
        if ($managerId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $orderId = filter_var(
            $this->app->request()->data->order_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($orderId === false || $orderId === null) {
            $this->app->halt(400, 'Identifiant de commande invalide.');
            return;
        }

        try {
            $validated = (new CommandeModel($this->db))->validateForManager((int) $orderId, $managerId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        if (!$validated) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->session->set('manager_flash', 'La commande a été validée.');
        $this->app->redirect($this->config->baseUrl() . 'gestionnaire');
    }

    public function shipOrder(): void
    {
        $managerId = $this->requireUserId();
        if ($managerId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $orderId = filter_var(
            $this->app->request()->data->order_id ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($orderId === false || $orderId === null) {
            $this->app->halt(400, 'Identifiant de commande invalide.');
            return;
        }

        try {
            $shipped = (new CommandeModel($this->db))->shipForManager((int) $orderId, $managerId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        if (!$shipped) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->session->set('manager_flash', 'La commande a été marquée comme expédiée.');
        $this->app->redirect($this->config->baseUrl() . 'gestionnaire');
    }

    /**
     * @param array<string,string> $productForm
     */
    private function renderManagerPage(
        ?string $successMessage,
        ?string $errorMessage,
        array $productForm,
        ?int $editingProductId = null
    ): void {
        $overview = (new CommandeModel($this->db))->managerOverview();
        $this->renderPage('shop/manager', 'gestionnaire', array_merge($overview, [
            'categories' => (new CategorieModel($this->db))->allForSelect(),
            'products' => (new ProduitModel($this->db))->findAll(),
            'successMessage' => $successMessage,
            'errorMessage' => $errorMessage,
            'productForm' => $productForm,
            'editingProductId' => $editingProductId,
        ]));
    }

    private function storeProductImage(): ?string
    {
        $uploadedFiles = $this->app->request()->getUploadedFiles();
        $image = $uploadedFiles['image'] ?? null;
        if ($image === null) {
            return null;
        }
        if (!$image instanceof UploadedFile) {
            throw new DomainException('Le fichier image envoyé est invalide.');
        }
        if ($image->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($image->getError() !== UPLOAD_ERR_OK) {
            throw new DomainException('Le téléversement de l’image a échoué. Réessayez.');
        }
        if ($image->getSize() < 1 || $image->getSize() > 5 * 1024 * 1024) {
            throw new DomainException('L’image doit peser au maximum 5 Mo.');
        }

        $temporaryPath = $image->getTempName();
        if (!is_file($temporaryPath) || !is_readable($temporaryPath)) {
            throw new DomainException('Le fichier image envoyé est invalide.');
        }

        $imageInfo = @getimagesize($temporaryPath);
        if (!is_array($imageInfo)) {
            throw new DomainException('Le fichier envoyé ne contient pas une image valide.');
        }

        $extensions = [
            'image/avif' => 'avif',
            'image/gif' => 'gif',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $mimeType = $imageInfo['mime'];
        if (!isset($extensions[$mimeType])) {
            throw new DomainException('Format d’image non pris en charge.');
        }

        if (
            $imageInfo[0] < 1
            || $imageInfo[1] < 1
            || $imageInfo[0] > 8000
            || $imageInfo[1] > 8000
            || $imageInfo[0] * $imageInfo[1] > 40000000
        ) {
            throw new DomainException('Le fichier envoyé ne contient pas une image valide.');
        }

        $relativeDirectory = 'public/assets/images/products';
        $absoluteDirectory = dirname(__DIR__, 2) . '/' . $relativeDirectory;
        if (!is_dir($absoluteDirectory) && !mkdir($absoluteDirectory, 0755, true) && !is_dir($absoluteDirectory)) {
            throw new \RuntimeException('Impossible de créer le dossier des images.');
        }
        if (!is_writable($absoluteDirectory)) {
            throw new \RuntimeException('Le dossier des images n’est pas accessible en écriture.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        if (!move_uploaded_file($temporaryPath, $absoluteDirectory . '/' . $filename)) {
            throw new \RuntimeException('Impossible de déplacer le fichier téléversé.');
        }

        return 'assets/images/products/' . $filename;
    }
}
