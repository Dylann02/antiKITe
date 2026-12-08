<?php
/** @var string $baseUrl */
/** @var \Closure(string): string $escape */
$pageTitle = 'Panier et commande';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Panier #PAN-104 · 2 articles</p>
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
                    <tr>
                        <td><div class="basket-product"><span class="basket-art" aria-hidden="true">🕰️</span><span><strong>Pendule cartel Louis XV</strong><small class="mono">#ANT-001 · XVIIIe</small></span></div></td>
                        <td class="mono">1 850,00 €</td>
                        <td><span class="quantity"><button type="button" aria-label="Diminuer la quantité">−</button><span>1</span><button type="button" aria-label="Augmenter la quantité">+</button></span></td>
                        <td class="mono">1 850,00 €</td>
                        <td><button class="button button-secondary add-button" type="button" aria-label="Retirer la pendule">×</button></td>
                    </tr>
                    <tr>
                        <td><div class="basket-product"><span class="basket-art" aria-hidden="true">🪔</span><span><strong>Lampe de bureau Art Déco</strong><small class="mono">#ANT-003 · 1925</small></span></div></td>
                        <td class="mono">640,00 €</td>
                        <td><span class="quantity"><button type="button" aria-label="Diminuer la quantité">−</button><span>1</span><button type="button" aria-label="Augmenter la quantité">+</button></span></td>
                        <td class="mono">640,00 €</td>
                        <td><button class="button button-secondary add-button" type="button" aria-label="Retirer la lampe">×</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <aside>
        <section class="panel">
            <div class="panel-body">
                <h2 class="section-title">Adresse de livraison</h2>
                <p class="subheading">Sélectionnée depuis votre carnet d'adresses.</p>
                <address class="address">Claire Delacroix<br>14 Rue de Turenne<br>75004 Paris · France<br>+33 6 42 18 90 11</address>
            </div>
        </section>
        <section class="panel">
            <div class="panel-body">
                <h2 class="section-title">Récapitulatif</h2>
                <div class="summary-row"><span>Sous-total articles</span><span class="mono">2 490,00 €</span></div>
                <div class="summary-row"><span>Transport sécurisé</span><span class="mono">85,00 €</span></div>
                <div class="summary-row summary-total"><span>Total TTC</span><span class="mono">2 575,00 €</span></div>
                <button class="button full-width" type="button">Valider la commande</button>
            </div>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
