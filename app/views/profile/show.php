<?php
/** @var string $baseUrl */
/** @var array{id:int,nom:string,prenom:string,email:string,telephone:?string,created_at:?string} $profile */
/** @var string|null $successMessage */
$pageTitle = 'Mon profil';
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Espace personnel</p>
        <h1>Mon profil</h1>
        <p>Consultez les informations associées à votre compte.</p>
    </div>
    <a class="icon-button" href="<?= $escape($baseUrl . 'profil/modifier') ?>"
       aria-label="Modifier mon profil" title="Modifier mon profil">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>
        </svg>
    </a>
</section>

<?php if (is_string($successMessage) && $successMessage !== ''): ?>
    <p class="manager-feedback manager-feedback-success" role="status"><?= $escape($successMessage) ?></p>
<?php endif; ?>

<section class="panel profile-panel">
    <div class="panel-body">
        <dl class="profile-details">
            <div><dt>Prénom</dt><dd><?= $escape($profile['prenom']) ?></dd></div>
            <div><dt>Nom</dt><dd><?= $escape($profile['nom']) ?></dd></div>
            <div><dt>Adresse email</dt><dd><?= $escape($profile['email']) ?></dd></div>
            <div><dt>Téléphone</dt><dd><?= $escape($profile['telephone'] !== null && $profile['telephone'] !== '' ? $profile['telephone'] : 'Non renseigné') ?></dd></div>
        </dl>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>