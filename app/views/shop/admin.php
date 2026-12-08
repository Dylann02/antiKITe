<?php
$pageTitle = 'Tableau de bord';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Supervision générale · décembre 2026</p>
        <h1>Tableau de bord administrateur</h1>
    </div>
    <span class="eyebrow">Dernière mise à jour : 07/12/2026</span>
</section>

<section class="metric-grid" aria-label="Indicateurs généraux">
    <article class="metric-card"><span>Chiffre d'affaires</span><strong>28 450,00 €</strong><small>+14 % par rapport à novembre</small></article>
    <article class="metric-card"><span>Commandes totales</span><strong>19</strong><small>3 en attente · 16 validées</small></article>
    <article class="metric-card"><span>Antiquités actives</span><strong>42</strong><small>7 catégories répertoriées</small></article>
    <article class="metric-card"><span>Pièces uniques</span><strong>31</strong><small>Stock = 1 exemplaire</small></article>
</section>

<div class="dashboard-layout">
    <section class="panel">
        <div class="panel-heading"><h2>Suivi des commandes récentes</h2></div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Réf.</th><th>Client</th><th>Gestionnaire</th><th>Statut</th><th>Total</th></tr></thead>
                <tbody>
                    <tr><td class="mono">#CMD-041</td><td>Claire Delacroix</td><td>—</td><td><span class="status status-warning">En attente</span></td><td class="mono">2 575,00 €</td></tr>
                    <tr><td class="mono">#CMD-040</td><td>Julien Lefèvre</td><td>—</td><td><span class="status status-warning">En attente</span></td><td class="mono">1 290,00 €</td></tr>
                    <tr><td class="mono">#CMD-039</td><td>Sophie Renaud</td><td>Marc Vasseur</td><td><span class="status status-success">Validée</span></td><td class="mono">780,00 €</td></tr>
                    <tr><td class="mono">#CMD-038</td><td>Antoine Mercier</td><td>Marc Vasseur</td><td><span class="status status-success">Validée</span></td><td class="mono">3 140,00 €</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading"><h2>Répartition des ventes par catégorie</h2></div>
        <div class="panel-body">
            <div class="bar-row"><span>Horlogerie</span><span class="bar"><span class="bar-fill-82"></span></span><span class="mono">18 420 € · 36 %</span></div>
            <div class="bar-row"><span>Mobilier</span><span class="bar"><span class="bar-fill-61"></span></span><span class="mono">8 150 € · 29 %</span></div>
            <div class="bar-row"><span>Céramique</span><span class="bar"><span class="bar-fill-40"></span></span><span class="mono">5 280 € · 19 %</span></div>
            <div class="bar-row"><span>Luminaires</span><span class="bar"><span class="bar-fill-30"></span></span><span class="mono">4 600 € · 16 %</span></div>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
