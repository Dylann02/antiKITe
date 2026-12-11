<?php
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var array{id:int,nom:string,prenom:string,email:string,telephone:?string,created_at:?string} $profile */
/** @var string|null $errorMessage */
$pageTitle = 'Modifier mon profil';
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Espace personnel</p>
        <h1>Modifier mon profil</h1>
        <p>Mettez à jour les informations de votre compte.</p>
    </div>
    <a class="button button-secondary" href="<?= $escape($baseUrl . 'profil') ?>">Annuler</a>
</section>

<?php if (is_string($errorMessage) && $errorMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-error" role="alert"><?= $escape($errorMessage) ?></p>
<?php endif; ?>

<section class="panel profile-panel">
    <div class="panel-body">
        <form action="<?= $escape($baseUrl . 'profil/modifier') ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="profile-first-name">Prénom</label>
                    <input id="profile-first-name" name="prenom" type="text" autocomplete="given-name"
                           maxlength="100" value="<?= $escape($profile['prenom']) ?>" required>
                </div>
                <div class="field">
                    <label for="profile-last-name">Nom</label>
                    <input id="profile-last-name" name="nom" type="text" autocomplete="family-name"
                           maxlength="100" value="<?= $escape($profile['nom']) ?>" required>
                </div>
                <div class="field">
                    <label for="profile-email">Adresse email</label>
                    <input id="profile-email" name="email" type="email" autocomplete="email"
                           maxlength="254" value="<?= $escape($profile['email']) ?>" required>
                </div>
                <div class="field">
                    <label for="profile-phone">Téléphone</label>
                    <input id="profile-phone" name="telephone" type="tel" autocomplete="tel"
                           maxlength="32" value="<?= $escape($profile['telephone'] ?? '') ?>">
                </div>
                <div class="field field-wide">
                    <button class="button" type="submit">Enregistrer les modifications</button>
                </div>
            </div>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>