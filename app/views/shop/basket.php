<?php
/** @var string $baseUrl */
/** @var \Closure(string): string $escape */
/** @var string $csrfToken */
/** @var int|null $basketId */
/** @var list<array{productId: int, name: string, urlimage: ?string, epoque: ?string, quantity: int, unitPrice: float, subtotal: float}> $items */
/** @var int $itemCount */
/** @var float $subtotal */
/** @var float $shippingCost */
/** @var float $total */
/** @var array{nom: string, prenom: string, telephone: ?string, rue: string, ville: string, code_postal: string, pays: string}|null $address */
$pageTitle = 'Panier et commande';
$price = static function (float $amount): string {
    return number_format($amount, 2, ',', ' ') . ' €';
};
$basketReference = $basketId === null ? '—' : sprintf('PAN-%03d', $basketId);
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Panier #<?= $escape($basketReference) ?> · <?= $itemCount ?> article<?= $itemCount > 1 ? 's' : '' ?></p>
        <h1>Panier et validation de commande</h1>
    </div>
    <a class="button button-secondary" href="<?= $escape($baseUrl . 'catalogue') ?>">← Retour au catalogue</a>
</section>

<div class="basket-layout">
    <section class="panel">
        <div class="table-wrap">
            <table class="basket-table">
                <thead>
                    <tr><th>Antiquité</th><th>Prix unitaire</th><th>Quantité</th><th>Sous-total</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php if ($items === []): ?>
                        <tr><td colspan="5">Votre panier est vide. <a href="<?= $escape($baseUrl . 'catalogue') ?>">Découvrir le catalogue</a></td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <div class="basket-product">
                                        <?php if ($item['urlimage'] !== null): ?>
                                            <img class="basket-art" src="<?= $escape($baseUrl . $item['urlimage']) ?>" alt="" loading="lazy">
                                        <?php else: ?>
                                            <span class="basket-art" aria-hidden="true">🏺</span>
                                        <?php endif; ?>
                                        <span>
                                            <strong><?= $escape($item['name']) ?></strong>
                                            <?php if ($item['epoque'] !== null && $item['epoque'] !== ''): ?>
                                                <small class="mono"><?= $escape($item['epoque']) ?></small>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="mono"><?= $escape($price($item['unitPrice'])) ?></td>
                                <td>
                                    <div class="quantity">
                                        <form action="<?= $escape($baseUrl . 'panier/quantite') ?>" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="product_id" value="<?= $item['productId'] ?>">
                                            <input type="hidden" name="quantity" value="<?= $item['quantity'] - 1 ?>">
                                            <button type="submit" aria-label="Diminuer la quantité"<?= $item['quantity'] <= 1 ? ' disabled' : '' ?>>−</button>
                                        </form>
                                        <span><?= $item['quantity'] ?></span>
                                        <form action="<?= $escape($baseUrl . 'panier/quantite') ?>" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="product_id" value="<?= $item['productId'] ?>">
                                            <input type="hidden" name="quantity" value="<?= $item['quantity'] + 1 ?>">
                                            <button type="submit" aria-label="Augmenter la quantité">+</button>
                                        </form>
                                    </div>
                                </td>
                                <td class="mono"><?= $escape($price($item['subtotal'])) ?></td>
                                <td>
                                    <form action="<?= $escape($baseUrl . 'panier/retirer') ?>" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="product_id" value="<?= $item['productId'] ?>">
                                        <button class="button button-secondary add-button" type="submit" aria-label="Retirer <?= $escape($item['name']) ?>">×</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <aside>
        <section class="panel">
            <div class="panel-body">
                <h2 class="section-title">Adresse de livraison</h2>
                <?php if ($address === null): ?>
                    <p class="subheading">Aucune adresse enregistrée.</p>
                <?php else: ?>
                    <p class="subheading">Adresse enregistrée dans votre carnet.</p>
                    <address class="address">
                        <?= $escape($address['prenom'] . ' ' . $address['nom']) ?><br>
                        <?= $escape($address['rue']) ?><br>
                        <?= $escape($address['code_postal'] . ' ' . $address['ville']) ?> · <?= $escape($address['pays']) ?>
                        <?php if ($address['telephone'] !== null && $address['telephone'] !== ''): ?>
                            <br><?= $escape($address['telephone']) ?>
                        <?php endif; ?>
                    </address>
                <?php endif; ?>
            </div>
        </section>
        <section class="panel">
            <div class="panel-body">
                <h2 class="section-title">Récapitulatif</h2>
                <div class="summary-row"><span>Sous-total articles</span><span class="mono"><?= $escape($price($subtotal)) ?></span></div>
                <div class="summary-row"><span>Transport sécurisé</span><span class="mono"><?= $escape($price($shippingCost)) ?></span></div>
                <div class="summary-row summary-total"><span>Total TTC</span><span class="mono"><?= $escape($price($total)) ?></span></div>
                <p class="subheading">La validation des commandes n’est pas encore disponible.</p>
            </div>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
