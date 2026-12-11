<?php
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var mixed $authUser */
/** @var array{revenue:float,orderCount:int,pendingCount:int,validatedCount:int,shippedCount:int,activeProductCount:int,categoryCount:int,uniquePieceCount:int} $metrics */
/** @var list<array{id:int,reference:string,customer:string,manager:string,city:string,date:string,status:string,total:float}> $recentOrders */
/** @var list<array{name:string,revenue:float,percentage:int}> $categorySales */
/** @var list<array{id:int,name:string,deletedAt:?string,hasOrders:bool}> $products */
/** @var list<array<string,mixed>> $users */
/** @var list<array<string,mixed>> $roles */
/** @var string $updatedAt */
$pageTitle = 'Tableau de bord';
$metrics = is_array($metrics ?? null) ? $metrics : [];
$recentOrders = is_array($recentOrders ?? null) ? $recentOrders : [];
$categorySales = is_array($categorySales ?? null) ? $categorySales : [];
$products = is_array($products ?? null) ? $products : [];
$users = is_array($users ?? null) ? $users : [];
$roles = is_array($roles ?? null) ? $roles : [];
$currentUserId = is_array($authUser ?? null) ? (int) ($authUser['id'] ?? 0) : 0;
$updatedAt = is_string($updatedAt ?? null) ? $updatedAt : date('d/m/Y H:i');
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$money = static function ($amount): string {
    return number_format((float) $amount, 2, ',', ' ') . ' €';
};
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Supervision générale · données en direct</p>
        <h1>Tableau de bord administrateur</h1>
    </div>
    <div>
        <a class="button button-secondary" href="<?= $escape($baseUrl) ?>admin/journal">Journal des actions</a>
        <span class="eyebrow">Données chargées le <?= $escape($updatedAt) ?></span>
    </div>
</section>

<?php if (is_string($successMessage ?? null) && $successMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-success" role="status"><?= $escape($successMessage) ?></p>
<?php endif; ?>
<?php if (is_string($errorMessage ?? null) && $errorMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Gestion des rôles</h2>
            <p class="subheading">Les changements sont ajoutés au journal des actions sensibles.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Utilisateur</th><th>Rôle actuel</th><th>Nouveau rôle</th></tr></thead>
            <tbody>
                <?php if ($users === []): ?>
                    <tr><td colspan="3" class="subheading">Aucun utilisateur enregistré.</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php if (!is_array($user)) { continue; } ?>
                        <tr>
                            <td><?= $escape(trim((string) ($user['prenom'] ?? '') . ' ' . (string) ($user['nom'] ?? ''))) ?></td>
                            <td><?= $escape($user['role'] ?? '') ?></td>
                            <td>
                                <?php if ((int) ($user['id'] ?? 0) === $currentUserId): ?>
                                    <span class="subheading">Votre propre rôle ne peut pas être modifié ici.</span>
                                <?php else: ?>
                                    <form class="role-form" action="<?= $escape($baseUrl) ?>admin/utilisateurs/role" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="user_id" value="<?= $escape($user['id'] ?? '') ?>">
                                        <label class="visually-hidden" for="role-<?= $escape($user['id'] ?? '') ?>">Rôle de <?= $escape(trim((string) ($user['prenom'] ?? '') . ' ' . (string) ($user['nom'] ?? ''))) ?></label>
                                        <select id="role-<?= $escape($user['id'] ?? '') ?>" name="role_id">
                                            <?php foreach ($roles as $role): ?>
                                                <?php if (!is_array($role)) { continue; } ?>
                                                <option value="<?= $escape($role['id'] ?? '') ?>"<?= (int) ($role['id'] ?? 0) === (int) ($user['role_id'] ?? 0) ? ' selected' : '' ?>>
                                                    <?= $escape($role['libelle'] ?? '') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="button button-secondary" type="submit">Enregistrer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="metric-grid" aria-label="Indicateurs généraux">
    <article class="metric-card">
        <span>Chiffre d'affaires confirmé</span>
        <strong><?= $escape($money($metrics['revenue'] ?? 0)) ?></strong>
        <small>Commandes validées ou expédiées</small>
    </article>
    <article class="metric-card">
        <span>Commandes totales</span>
        <strong><?= $escape($metrics['orderCount'] ?? 0) ?></strong>
        <small><?= $escape($metrics['pendingCount'] ?? 0) ?> en attente · <?= $escape($metrics['validatedCount'] ?? 0) ?> validées · <?= $escape($metrics['shippedCount'] ?? 0) ?> expédiées</small>
    </article>
    <article class="metric-card">
        <span>Antiquités actives</span>
        <strong><?= $escape($metrics['activeProductCount'] ?? 0) ?></strong>
        <small><?= $escape($metrics['categoryCount'] ?? 0) ?> catégories répertoriées</small>
    </article>
    <article class="metric-card">
        <span>Pièces uniques</span>
        <strong><?= $escape($metrics['uniquePieceCount'] ?? 0) ?></strong>
        <small>Articles actifs avec un seul exemplaire en stock</small>
    </article>
</section>

<div class="dashboard-layout">
    <section class="panel">
        <div class="panel-heading"><h2>Suivi des commandes récentes</h2></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Réf.</th><th>Client</th><th>Gestionnaire</th><th>Statut</th><th>Total</th><th>Détail</th></tr></thead>
                <tbody>
                    <?php if ($recentOrders === []): ?>
                        <tr><td colspan="6" class="subheading">Aucune commande enregistrée.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentOrders as $order): ?>
                            <?php $statusClass = $order['status'] === 'En attente' ? 'status-warning' : 'status-success'; ?>
                            <tr>
                                <td class="mono"><?= $escape($order['reference']) ?></td>
                                <td>
                                    <?= $escape($order['customer'] !== '' ? $order['customer'] : 'Client inconnu') ?><br>
                                    <span class="subheading"><?= $escape($order['city']) ?> · <?= $escape($order['date']) ?></span>
                                </td>
                                <td><?= $escape($order['manager'] !== '' ? $order['manager'] : '—') ?></td>
                                <td><span class="status <?= $escape($statusClass) ?>"><?= $escape($order['status']) ?></span></td>
                                <td class="mono"><?= $escape($money($order['total'])) ?></td>
                                <td><a class="button button-secondary" href="<?= $escape($baseUrl) ?>admin/commande?id=<?= $escape($order['id']) ?>">Historique</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading"><h2>Répartition des ventes par catégorie</h2></div>
        <div class="panel-body">
            <?php if ($categorySales === []): ?>
                <p class="subheading">Aucune vente confirmée par catégorie pour le moment.</p>
            <?php else: ?>
                <?php foreach ($categorySales as $category): ?>
                    <?php $percentage = max(0, min(100, (int) $category['percentage'])); ?>
                    <div class="bar-row">
                        <span><?= $escape($category['name']) ?></span>
                        <progress class="sales-progress" max="100" value="<?= $percentage ?>"
                                  aria-label="Part des ventes pour <?= $escape($category['name']) ?>"><?= $percentage ?>%</progress>
                        <span class="mono"><?= $escape($money($category['revenue'])) ?> · <?= $percentage ?> %</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Suppression définitive des produits</h2>
            <p class="subheading">Les produits liés à une commande sont conservés pour préserver l’historique.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Produit</th><th>État</th><th>Action</th></tr></thead>
            <tbody>
                <?php if ($products === []): ?>
                    <tr><td colspan="3" class="subheading">Aucun produit enregistré.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                        <?php if (!is_array($product)) { continue; } ?>
                        <tr>
                            <td><?= $escape($product['name'] ?? '') ?></td>
                            <td><?= ($product['deletedAt'] ?? null) !== null ? 'Retiré du catalogue' : 'Au catalogue' ?></td>
                            <td>
                                <?php if (($product['hasOrders'] ?? false) === true): ?>
                                    <span class="subheading">Conservé : commande liée</span>
                                <?php else: ?>
                                    <form action="<?= $escape($baseUrl) ?>admin/produits/supprimer-definitivement" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="product_id" value="<?= $escape($product['id'] ?? '') ?>">
                                        <button class="button" type="submit">Supprimer définitivement</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
