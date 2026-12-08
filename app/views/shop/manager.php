<?php
$pageTitle = 'Espace gestionnaire';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Espace gestionnaire</p>
        <h1>Suivi et validation des commandes</h1>
        <p>Gérez l'inventaire et suivez les commandes clients.</p>
    </div>
</section>

<div class="manager-layout">
    <section class="panel">
        <div class="panel-heading">
            <div><p class="eyebrow">Table produit</p><h2>Ajouter une antiquité</h2></div>
        </div>
        <div class="panel-body">
            <form>
                <div class="form-grid">
                    <div class="field field-wide"><label for="product-name">Nom de l'objet</label><input id="product-name" type="text" placeholder="Ex. Commode sauteuse Louis XVI"></div>
                    <div class="field"><label for="product-category">Catégorie</label><select id="product-category"><option>Horlogerie</option><option>Mobilier</option><option>Céramique</option></select></div>
                    <div class="field"><label for="product-era">Époque</label><input id="product-era" type="text" placeholder="Ex. XVIIIe"></div>
                    <div class="field"><label for="product-state">État</label><select id="product-state"><option>Parfait état</option><option>Bon état</option><option>À restaurer</option></select></div>
                    <div class="field"><label for="product-price">Prix (€)</label><input id="product-price" type="number" placeholder="1450.00"></div>
                    <div class="field"><label for="product-stock">Stock</label><input id="product-stock" type="number" value="1"></div>
                    <div class="field field-wide"><label for="product-description">Description</label><textarea id="product-description" placeholder="Matériaux, provenance, dimensions..."></textarea></div>
                    <div class="field field-wide"><button class="button" type="button">Enregistrer l'antiquité</button></div>
                </div>
            </form>
        </div>
    </section>

    <section>
        <div class="manager-stats">
            <article class="metric-card"><span>En attente</span><strong>3</strong><small>À valider</small></article>
            <article class="metric-card"><span>Validées</span><strong>12</strong><small>Prêtes pour envoi</small></article>
            <article class="metric-card"><span>Expédiées</span><strong>4</strong><small>Cette semaine</small></article>
        </div>
        <section class="panel">
            <div class="panel-heading"><h2>Commandes récentes</h2><span class="eyebrow">Dernières mises à jour</span></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Réf.</th><th>Client & ville</th><th>Total</th><th>Statut</th><th>Action</th></tr></thead>
                    <tbody>
                        <tr><td class="mono">#CMD-041</td><td>Claire Delacroix<br><span class="subheading">Paris · 07/12/2026</span></td><td class="mono">2 575,00 €</td><td><span class="status status-warning">En attente</span></td><td><button class="button add-button" type="button">Valider</button></td></tr>
                        <tr><td class="mono">#CMD-040</td><td>Julien Lefèvre<br><span class="subheading">Lyon · 06/12/2026</span></td><td class="mono">1 290,00 €</td><td><span class="status status-warning">En attente</span></td><td><button class="button add-button" type="button">Valider</button></td></tr>
                        <tr><td class="mono">#CMD-039</td><td>Sophie Renaud<br><span class="subheading">Bordeaux · 05/12/2026</span></td><td class="mono">780,00 €</td><td><span class="status status-success">Validée</span></td><td class="subheading">M. Vasseur</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
