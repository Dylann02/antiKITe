<?php
/** @var string $baseUrl */
/** @var string $cspNonce */
/** @var \Closure(string): string $escape */
/** @var string $csrfToken */
/** @var mixed $authUser */
/** @var list<array{id: int, name: string, description: ?string, image: ?string, urlimage: ?string, price: float, stock: int, epoque: ?string, etat: ?string, category: string}> $products */
/** @var list<array{id:int,libelle:string}> $categoryOptions */
/** @var list<string> $stateOptions */
$pageTitle = 'Catalogue';
$categoryOptions = is_array($categoryOptions ?? null) ? $categoryOptions : [];
$stateOptions = is_array($stateOptions ?? null) ? $stateOptions : [];
$selectedCategory = isset($selectedCategory) && is_int($selectedCategory) ? $selectedCategory : null;
$selectedState = is_string($selectedState ?? null) ? $selectedState : '';
$price = static function (float $amount): string {
    return number_format($amount, 2, ',', ' ') . ' €';
};
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Inventaire disponible · <?= count($products) ?> pièce<?= count($products) > 1 ? 's' : '' ?></p>
        <h1>Pièces d'époque authentifiées</h1>
        <p>Sélection de mobilier, horlogerie, luminaires et objets de curiosité contrôlés par nos experts.</p>
    </div>
</section>

<?php if (is_string($successMessage ?? null) && $successMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-success" role="status"><?= $escape($successMessage) ?></p>
<?php endif; ?>

<form class="filter-form catalogue-filter" action="<?= $escape($baseUrl . 'catalogue') ?>" method="get">
    <div class="field">
        <label for="catalogue-category">Catégorie</label>
        <select id="catalogue-category" name="categorie">
            <option value="">Toutes les catégories</option>
            <?php foreach ($categoryOptions as $category): ?>
                <?php if (!isset($category['id'], $category['libelle'])) { continue; } ?>
                <option value="<?= $escape((string) $category['id']) ?>" <?= $selectedCategory === $category['id'] ? 'selected' : '' ?>>
                    <?= $escape($category['libelle']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="catalogue-state">État</label>
        <select id="catalogue-state" name="etat">
            <option value="">Tous les états</option>
            <?php foreach ($stateOptions as $stateOption): ?>
                <option value="<?= $escape($stateOption) ?>" <?= $selectedState === $stateOption ? 'selected' : '' ?>>
                    <?= $escape($stateOption) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="button" type="submit">Filtrer</button>
    <?php if ($selectedCategory !== null || $selectedState !== ''): ?>
        <a class="button button-secondary" href="<?= $escape($baseUrl . 'catalogue') ?>">Effacer les filtres</a>
    <?php endif; ?>
</form>

<section class="product-grid" aria-label="Antiquités disponibles">
    <?php if ($products === []): ?>
        <p class="subheading">Aucun article n’est actuellement disponible.</p>
    <?php else: ?>
        <?php foreach ($products as $product): ?>
            <article class="product-card">
                <div class="product-card-header">
                    <span class="product-code">#ANT-<?= $product['id'] ?></span>
                    <span class="stock">Stock <?= $product['stock'] ?></span>
                </div>
                <a class="product-detail-link" href="<?= $escape($baseUrl . 'catalogue/produit?id=' . $product['id']) ?>" aria-label="Voir les détails de <?= $escape($product['name']) ?>">
                    <div class="product-art">
                    <?php if ($product['urlimage'] !== null): ?>
                        <img class="product-image" src="<?= $escape($baseUrl . $product['urlimage']) ?>" alt="<?= $escape($product['name']) ?>" loading="lazy">
                    <?php else: ?>
                        <span aria-hidden="true">🏺</span>
                    <?php endif; ?>
                    </div>
                </a>
                <div class="product-card-body">
                    <h2><a class="product-title-link" href="<?= $escape($baseUrl . 'catalogue/produit?id=' . $product['id']) ?>"><?= $escape($product['name']) ?></a></h2>
                    <p>
                        <?= $escape($product['category']) ?>
                        <?php if ($product['epoque'] !== null && $product['epoque'] !== ''): ?>
                            · <?= $escape($product['epoque']) ?>
                        <?php endif; ?>
                        <?php if ($product['etat'] !== null && $product['etat'] !== ''): ?>
                            · <?= $escape($product['etat']) ?>
                        <?php endif; ?>
                    </p>
                    <?php if ($product['description'] !== null && $product['description'] !== ''): ?>
                        <p><?= $escape($product['description']) ?></p>
                    <?php endif; ?>
                </div>
                <div class="product-card-footer">
                    <span class="price"><?= $escape($price($product['price'])) ?></span>
                    <?php if (is_array($authUser) && ($authUser['role'] ?? null) === 'utilisateur'): ?>
                        <form action="<?= $escape($baseUrl . 'panier/ajouter') ?>" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                            <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                            <button class="button add-button" type="submit"<?= $product['stock'] < 1 ? ' disabled' : '' ?>>
                                <?= $product['stock'] < 1 ? 'Épuisé' : 'Ajouter au panier' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if (is_array($authUser) && ($authUser['role'] ?? null) === 'gestionnaire'): ?>
                        <div class="manager-product-actions" aria-label="Gestion du produit">
                            <a class="icon-button" href="<?= $escape($baseUrl . 'gestionnaire?modifier=' . $product['id']) ?>"
                               aria-label="Modifier <?= $escape($product['name']) ?>" title="Modifier le produit">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>
                                </svg>
                            </a>
                            <form action="<?= $escape($baseUrl . 'gestionnaire/produits/supprimer') ?>" method="post"
                                  data-confirm="Voulez-vous vraiment supprimer ce produit ?">
                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                <button class="icon-button icon-button-danger" type="submit"
                                        aria-label="Supprimer <?= $escape($product['name']) ?>" title="Supprimer le produit">
                                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/>
                                        <path d="M10 11v5M14 11v5"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php if (is_array($authUser) && ($authUser['role'] ?? null) === 'gestionnaire'): ?>
    <script nonce="<?= $escape($cspNonce ?? '') ?>" src="<?= $escape($baseUrl . 'assets/js/confirm-delete.js') ?>" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/../partials/footer.php'; ?>
