<?php
/** @var string $baseUrl */
/** @var string $csrfToken */
$pageTitle = 'Espace gestionnaire';
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$productForm = is_array($productForm ?? null) ? $productForm : [];
$editingProductId = isset($editingProductId) && is_int($editingProductId) ? $editingProductId : null;
$categories = is_array($categories ?? null) ? $categories : [];
$products = is_array($products ?? null) ? $products : [];
$recentOrders = is_array($recentOrders ?? null) ? $recentOrders : [];
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Espace gestionnaire</p>
        <h1>Suivi et validation des commandes</h1>
        <p>Gérez l'inventaire et suivez les commandes clients.</p>
    </div>
</section>

<?php if (is_string($successMessage ?? null) && $successMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-success" role="status"><?= $escape($successMessage) ?></p>
<?php endif; ?>
<?php if (is_string($errorMessage ?? null) && $errorMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
<?php endif; ?>

<div class="manager-layout">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="eyebrow">Table produit</p>
                <h2><?= $editingProductId === null ? 'Ajouter une antiquité' : 'Modifier une antiquité' ?></h2>
            </div>
        </div>
        <div class="panel-body">
            <form action="<?= $escape($baseUrl . ($editingProductId === null ? 'gestionnaire/produits' : 'gestionnaire/produits/modifier')) ?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <?php if ($editingProductId !== null): ?>
                    <input type="hidden" name="product_id" value="<?= $editingProductId ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="field field-wide">
                        <label for="product-name">Nom de l'objet</label>
                        <input id="product-name" name="nom" type="text" required maxlength="200"
                               placeholder="Ex. Commode sauteuse Louis XVI"
                               value="<?= $escape($productForm['nom'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label for="product-category">Catégorie</label>
                        <select id="product-category" name="categorie_id" required>
                            <option value="">Choisir une catégorie</option>
                            <?php foreach ($categories as $category): ?>
                                <?php if (!is_array($category) || !isset($category['id'], $category['libelle'])) { continue; } ?>
                                <option value="<?= $escape($category['id']) ?>"
                                    <?= (string) ($productForm['categorie_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                                    <?= $escape($category['libelle']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="product-era">Époque</label>
                        <input id="product-era" name="epoque" type="text" placeholder="Ex. XVIIIe"
                               value="<?= $escape($productForm['epoque'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label for="product-state">État</label>
                        <select id="product-state" name="etat">
                            <option value="">Choisir un état</option>
                            <?php foreach (['Parfait état', 'Bon état', 'À restaurer'] as $condition): ?>
                                <option value="<?= $escape($condition) ?>"
                                    <?= ($productForm['etat'] ?? '') === $condition ? 'selected' : '' ?>>
                                    <?= $escape($condition) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="product-price">Prix (€)</label>
                        <input id="product-price" name="prix" type="number" min="0.01" step="0.01" required
                               placeholder="1450.00" value="<?= $escape($productForm['prix'] ?? '') ?>">
                    </div>
                    <div class="field">
                        <label for="product-stock">Stock</label>
                        <input id="product-stock" name="stock" type="number" min="0" step="1" required
                               value="<?= $escape($productForm['stock'] ?? '1') ?>">
                    </div>
                    <div class="field field-wide">
                        <label for="product-description">Description</label>
                        <textarea id="product-description" name="description"
                                  placeholder="Matériaux, provenance, dimensions..."><?= $escape($productForm['description'] ?? '') ?></textarea>
                    </div>
                    <div class="field field-wide">
                        <label for="product-image">Image de l'antiquité</label>
                        <input id="product-image" name="image" type="file"
                               accept="image/avif,image/gif,image/jpeg,image/png,image/webp">
                        <small>Facultative · AVIF, GIF, JPEG, PNG ou WebP · 5 Mo maximum.</small>
                    </div>
                    <div class="field field-wide">
                        <button class="button" type="submit" <?= $categories === [] ? 'disabled' : '' ?>>
                            <?= $editingProductId === null ? 'Enregistrer l’antiquité' : 'Enregistrer les modifications' ?>
                        </button>
                        <?php if ($editingProductId !== null): ?>
                            <a class="button button-secondary" href="<?= $escape($baseUrl . 'gestionnaire') ?>">Annuler</a>
                        <?php endif; ?>
                        <?php if ($categories === []): ?>
                            <small>Aucune catégorie n'est disponible. Ajoutez-en une avant de créer un produit.</small>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div><p class="eyebrow">Inventaire</p><h2>Produits au catalogue</h2></div>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Produit</th><th>Prix</th><th>Stock</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php if ($products === []): ?>
                        <tr><td colspan="4" class="subheading">Aucun produit au catalogue.</td></tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                            <?php if (!is_array($product)) { continue; } ?>
                            <tr>
                                <td><?= $escape($product['nom'] ?? '') ?></td>
                                <td class="mono"><?= $escape(number_format((float) ($product['prix'] ?? 0), 2, ',', ' ')) ?> €</td>
                                <td><?= $escape($product['stock'] ?? 0) ?></td>
                                <td>
                                    <form action="<?= $escape($baseUrl) ?>gestionnaire/produits/supprimer" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="product_id" value="<?= $escape($product['id'] ?? '') ?>">
                                        <button class="button" type="submit">Retirer du catalogue</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section>
        <div class="manager-stats">
            <article class="metric-card">
                <span>En attente</span>
                <strong><?= $escape($pendingCount ?? 0) ?></strong>
                <small>À valider</small>
            </article>
            <article class="metric-card">
                <span>Validées</span>
                <strong><?= $escape($validatedCount ?? 0) ?></strong>
                <small>Prêtes pour envoi</small>
            </article>
            <article class="metric-card">
                <span>Expédiées</span>
                <strong><?= $escape($shippedCount ?? 0) ?></strong>
                <small>Au total</small>
            </article>
        </div>
        <section class="panel">
            <div class="panel-heading">
                <h2>Commandes récentes</h2>
                <span class="eyebrow">Dernières mises à jour</span>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Réf.</th><th>Client &amp; ville</th><th>Total</th><th>Statut</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($recentOrders === []): ?>
                            <tr><td colspan="5" class="subheading">Aucune commande pour le moment.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentOrders as $order): ?>
                                <?php
                                if (!is_array($order)) {
                                    continue;
                                }
                                $status = (string) ($order['status'] ?? '');
                                $isPending = ($order['canValidate'] ?? false) === true;
                                $canShip = ($order['canShip'] ?? false) === true;
                                ?>
                                <tr>
                                    <td class="mono"><?= $escape($order['reference'] ?? '') ?></td>
                                    <td>
                                        <?= $escape(($order['customer'] ?? '') !== '' ? $order['customer'] : 'Client inconnu') ?><br>
                                        <span class="subheading">
                                            <?= $escape(($order['city'] ?? '') !== '' ? $order['city'] : 'Ville inconnue') ?>
                                            · <?= $escape($order['date'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td class="mono"><?= $escape(number_format((float) ($order['total'] ?? 0), 2, ',', ' ')) ?> €</td>
                                    <td>
                                        <span class="status <?= $isPending ? 'status-warning' : 'status-success' ?>">
                                            <?= $escape($status) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($isPending): ?>
                                            <form action="<?= $escape($baseUrl) ?>gestionnaire/commandes/valider" method="post">
                                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="order_id" value="<?= $escape($order['id'] ?? '') ?>">
                                                <button class="button add-button" type="submit">Valider</button>
                                            </form>
                                        <?php elseif ($canShip): ?>
                                            <form action="<?= $escape($baseUrl) ?>gestionnaire/commandes/expedier" method="post">
                                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                                <input type="hidden" name="order_id" value="<?= $escape($order['id'] ?? '') ?>">
                                                <button class="button add-button" type="submit">Marquer expédiée</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="subheading">Aucune action</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
