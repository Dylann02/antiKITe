<?php
/** @var string $baseUrl */
/** @var \Closure(string): string $escape */
/** @var string $csrfToken */
/** @var mixed $authUser */
/** @var list<array{id: int, name: string, description: ?string, image: ?string, urlimage: ?string, price: float, stock: int, epoque: ?string, etat: ?string, category: string}> $products */
$pageTitle = 'Catalogue';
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
                <div class="product-art">
                    <?php if ($product['urlimage'] !== null): ?>
                        <img class="product-image" src="<?= $escape($baseUrl . $product['urlimage']) ?>" alt="<?= $escape($product['name']) ?>" loading="lazy">
                    <?php else: ?>
                        <span aria-hidden="true">🏺</span>
                    <?php endif; ?>
                </div>
                <div class="product-card-body">
                    <h2><?= $escape($product['name']) ?></h2>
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
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
