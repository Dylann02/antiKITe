<?php
/** @var array{revenue:float,orderCount:int,pendingCount:int,validatedCount:int,shippedCount:int,activeProductCount:int,categoryCount:int,uniquePieceCount:int} $metrics */
/** @var list<array{reference:string,customer:string,manager:string,city:string,date:string,status:string,total:float}> $recentOrders */
/** @var list<array{name:string,revenue:float,percentage:int}> $categorySales */
/** @var string $updatedAt */
$pageTitle = 'Tableau de bord';
$metrics = is_array($metrics ?? null) ? $metrics : [];
$recentOrders = is_array($recentOrders ?? null) ? $recentOrders : [];
$categorySales = is_array($categorySales ?? null) ? $categorySales : [];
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
    <span class="eyebrow">Données chargées le <?= $escape($updatedAt) ?></span>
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
                <thead><tr><th>Réf.</th><th>Client</th><th>Gestionnaire</th><th>Statut</th><th>Total</th></tr></thead>
                <tbody>
                    <?php if ($recentOrders === []): ?>
                        <tr><td colspan="5" class="subheading">Aucune commande enregistrée.</td></tr>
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
<?php require __DIR__ . '/../partials/footer.php'; ?>
