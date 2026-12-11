<?php
/** @var string $baseUrl */
/** @var string $cspNonce */
/** @var string $csrfToken */
/** @var mixed $authUser */
/** @var array{id:int,name:string,description:?string,image:?string,urlimage:?string,price:float,stock:int,epoque:?string,etat:?string,category:string} $product */
$pageTitle = $product['name'];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$price = number_format($product['price'], 2, ',', ' ') . ' €';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow"><?= $escape($product['category']) ?> · Réf. #ANT-<?= $product['id'] ?></p>
        <h1><?= $escape($product['name']) ?></h1>
        <p>Détails de la pièce et disponibilité.</p>
    </div>
    <a class="button button-secondary" href="<?= $escape($baseUrl . 'catalogue') ?>">Retour au catalogue</a>
</section>

<section class="product-detail-layout">
    <div class="product-detail-art">
        <?php if ($product['urlimage'] !== null): ?>
            <img class="product-detail-image" src="<?= $escape($baseUrl . $product['urlimage']) ?>" alt="<?= $escape($product['name']) ?>">
        <?php else: ?>
            <span aria-hidden="true">🏺</span>
        <?php endif; ?>
    </div>
    <section class="product-detail-info" aria-label="Informations sur le produit">
        <p class="eyebrow">Description</p>
        <p><?= $escape($product['description'] !== null && $product['description'] !== '' ? $product['description'] : 'Aucune description disponible.') ?></p>
        <dl class="product-detail-list">
            <div><dt>Catégorie</dt><dd><?= $escape($product['category']) ?></dd></div>
            <div><dt>Époque</dt><dd><?= $escape($product['epoque'] !== null && $product['epoque'] !== '' ? $product['epoque'] : 'Non précisée') ?></dd></div>
            <div><dt>État</dt><dd><?= $escape($product['etat'] !== null && $product['etat'] !== '' ? $product['etat'] : 'Non précisé') ?></dd></div>
            <div><dt>Disponibilité</dt><dd><?= $product['stock'] > 0 ? 'En stock · ' . $product['stock'] : 'Épuisé' ?></dd></div>
        </dl>
        <p class="product-detail-price"><?= $escape($price) ?></p>

        <?php if (is_array($authUser) && ($authUser['role'] ?? null) === 'utilisateur'): ?>
            <form action="<?= $escape($baseUrl . 'panier/ajouter') ?>" method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                <button class="button" type="submit"<?= $product['stock'] < 1 ? ' disabled' : '' ?>>
                    <?= $product['stock'] < 1 ? 'Épuisé' : 'Ajouter à mon panier' ?>
                </button>
            </form>
        <?php elseif (is_array($authUser) && ($authUser['role'] ?? null) === 'gestionnaire'): ?>
            <div class="manager-product-actions product-detail-actions" aria-label="Gestion du produit">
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
            <script nonce="<?= $escape($cspNonce ?? '') ?>" src="<?= $escape($baseUrl . 'assets/js/confirm-delete.js') ?>" defer></script>
        <?php endif; ?>
    </section>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
