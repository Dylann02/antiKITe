<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Basket;
use App\Model\Category;
use App\Model\Address;
use App\Model\Order;
use App\Model\Product;
use App\Utils\AdminDashboardService;
use App\Utils\Config;
use DomainException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\UploadedFile;
use flight\Session;

class ShopPagesController
{
    /** @var Engine */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var SimplePdo */
    private $db;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        SimplePdo $db
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->db = $db;
    }

    public function catalogue(): void
    {
        $this->renderPage('shop/catalogue', 'catalogue', [
            'products' => (new Product($this->db))->activeForCatalogue(),
        ]);
    }

    public function basket(): void
    {
        $authUser = $this->session->get('auth_user');
        if (!is_array($authUser) || !isset($authUser['id']) || !is_int($authUser['id'])) {
            $this->app->halt(403, 'Compte utilisateur invalide.');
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
        $basketData = (new Basket($this->db))->pageDataForUser($authUser['id']);

        $this->renderPage('shop/basket', 'panier', array_merge($basketData, [
            'successMessage' => is_string($successMessage)
                ? $successMessage
                : (is_string($addressSuccess) ? $addressSuccess : null),
            'errorMessage' => is_string($addressError) ? $addressError : null,
        ]));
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
            (new Address($this->db))->createForUser($userId, $street, $city, $postalCode, $country);
        } catch (DomainException $e) {
            $this->session->set('address_error', $e->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'panier');
            return;
        }

        $this->session->set('address_flash', 'Votre adresse de livraison a été enregistrée.');
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function placeOrder(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        try {
            (new Order($this->db))->placeFromBasket($userId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->session->set('order_flash', 'Votre commande a été envoyée au gestionnaire pour validation.');
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function addToBasket(): void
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
            (new Basket($this->db))->addProduct($userId, (int) $productId);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function updateBasketQuantity(): void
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
            (new Basket($this->db))->changeProductQuantity($userId, (int) $productId, (int) $quantity);
        } catch (DomainException $e) {
            $this->app->halt(409, $e->getMessage());
            return;
        }

        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function removeFromBasket(): void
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

        (new Basket($this->db))->removeProduct($userId, (int) $productId);
        $this->app->redirect($this->config->baseUrl() . 'panier');
    }

    public function manager(): void
    {
        $successMessage = $this->session->get('manager_flash');
        if (is_string($successMessage)) {
            $this->session->delete('manager_flash');
        }

        $this->renderManagerPage(is_string($successMessage) ? $successMessage : null, null, []);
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

        $category = (new Category($this->db))->find((int) $categoryId);
        if (!$category->isHydrated()) {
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

        (new Product($this->db))->createForManager(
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
            $validated = (new Order($this->db))->validateForManager((int) $orderId, $managerId);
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
            $shipped = (new Order($this->db))->shipForManager((int) $orderId);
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

    public function admin(): void
    {
        $dashboard = (new AdminDashboardService($this->db))->getOverview();
        $this->renderPage('shop/admin', 'admin', $dashboard);
    }

    /**
     * @param array<string,string> $productForm
     */
    private function renderManagerPage(
        ?string $successMessage,
        ?string $errorMessage,
        array $productForm
    ): void {
        $overview = (new Order($this->db))->managerOverview();
        $this->renderPage('shop/manager', 'gestionnaire', array_merge($overview, [
            'categories' => (new Category($this->db))->allForSelect(),
            'successMessage' => $successMessage,
            'errorMessage' => $errorMessage,
            'productForm' => $productForm,
        ]));
    }

    /**
     * @param array<string,mixed> $pageData
     */
    private function renderPage(string $template, string $currentPage, array $pageData = []): void
    {
        $csrfToken = $this->session->get('csrf_token');
        $this->app->render($template, array_merge([
            'baseUrl' => $this->config->baseUrl(),
            'authUser' => $this->session->get('auth_user'),
            'csrfToken' => is_string($csrfToken) ? $csrfToken : '',
            'currentPage' => $currentPage,
        ], $pageData));
    }

    private function requireUserId(): ?int
    {
        $authUser = $this->session->get('auth_user');
        if (!is_array($authUser) || !isset($authUser['id']) || !is_int($authUser['id'])) {
            $this->app->halt(403, 'Compte utilisateur invalide.');
            return null;
        }

        return $authUser['id'];
    }

    private function requireValidCsrfToken(): bool
    {
        $data = $this->app->request()->data;
        $submittedToken = $data->csrf_token ?? null;
        $sessionToken = $this->session->get('csrf_token');
        if (
            is_string($submittedToken)
            && is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $submittedToken)
        ) {
            return true;
        }

        $this->app->halt(400, 'Jeton de sécurité invalide.');
        return false;
    }

    /**
     * Convert scalar form values to trimmed text and reject array/object input.
     *
     * @param mixed $value
     */
    private function requestString($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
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
