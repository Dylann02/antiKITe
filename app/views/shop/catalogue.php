<?php
/** @var string $baseUrl */
/** @var \Closure(string): string $escape */
$pageTitle = 'Catalogue';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Inventaire disponible · 8 pièces</p>
        <h1>Pièces d'époque authentifiées</h1>
        <p>Sélection de mobilier, horlogerie, luminaires et objets de curiosité contrôlés par nos experts.</p>
    </div>
    <form class="filter-form" action="<?= $escape($baseUrl . 'catalogue') ?>" method="get">
        <div class="field search-field">
            <label for="search">Rechercher une pièce</label>
            <input id="search" name="q" type="search" placeholder="Nom, époque, catégorie...">
        </div>
        <div class="field">
            <label for="category">Catégorie</label>
            <select id="category" name="categorie">
                <option>Toutes les catégories</option>
                <option>Horlogerie</option>
                <option>Céramique</option>
                <option>Luminaires</option>
                <option>Mobilier</option>
                <option>Curiosités</option>
            </select>
        </div>
        <button class="button" type="submit">Rechercher</button>
    </form>
</section>

<section class="product-grid" aria-label="Antiquités disponibles">
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-001</span><span class="stock">Stock 1</span></div>
        <div class="product-art" aria-hidden="true">🕰️</div>
        <div class="product-card-body"><h2>Pendule cartel Louis XV</h2><p>Horlogerie · XVIIIe · Bon état</p></div>
        <div class="product-card-footer"><span class="price">1 850,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-002</span><span class="stock">Stock 1</span></div>
        <div class="product-art" aria-hidden="true">🏺</div>
        <div class="product-card-body"><h2>Vase couvert Sèvres bleu cobalt</h2><p>Céramique · XIXe · Très bon état</p></div>
        <div class="product-card-footer"><span class="price">1 290,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-003</span><span class="stock">Stock 2</span></div>
        <div class="product-art" aria-hidden="true">🪔</div>
        <div class="product-card-body"><h2>Lampe de bureau Art Déco</h2><p>Luminaires · 1925 · Très bon état</p></div>
        <div class="product-card-footer"><span class="price">640,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-004</span><span class="stock">Stock 1</span></div>
        <div class="product-art" aria-hidden="true">🪞</div>
        <div class="product-card-body"><h2>Miroir Empire bois doré</h2><p>Miroirs · Empire · État d'usage</p></div>
        <div class="product-card-footer"><span class="price">920,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-005</span><span class="stock">Stock 1</span></div>
        <div class="product-art" aria-hidden="true">🫖</div>
        <div class="product-card-body"><h2>Théière en argent massif</h2><p>Argenterie · XIXe · Parfait état</p></div>
        <div class="product-card-footer"><span class="price">780,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-006</span><span class="stock">Stock 2</span></div>
        <div class="product-art" aria-hidden="true">🪑</div>
        <div class="product-card-body"><h2>Fauteuil médaillon Louis XVI</h2><p>Mobilier · XVIIIe · Restauré</p></div>
        <div class="product-card-footer"><span class="price">1 450,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-007</span><span class="stock">Stock 1</span></div>
        <div class="product-art" aria-hidden="true">🌐</div>
        <div class="product-card-body"><h2>Globe terrestre sur pied noyer</h2><p>Curiosités · XIXe · Bon état</p></div>
        <div class="product-card-footer"><span class="price">1 120,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
    <article class="product-card">
        <div class="product-card-header"><span class="product-code">#ANT-008</span><span class="stock">Stock 3</span></div>
        <div class="product-art" aria-hidden="true">🕯️</div>
        <div class="product-card-body"><h2>Bougeoir en bronze patiné</h2><p>Luminaires · XVIIIe · Patine d'origine</p></div>
        <div class="product-card-footer"><span class="price">390,00 €</span><button class="button add-button" type="button">Ajouter</button></div>
    </article>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
