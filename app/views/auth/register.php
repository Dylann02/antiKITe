<?php
/** @var string $baseUrl */
/** @var string $csrfToken */
/** @var string|null $error */
/** @var array{prenom:string,nom:string,email:string} $formData */
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$formData = is_array($formData ?? null) ? $formData : ['prenom' => '', 'nom' => '', 'email' => ''];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer un compte — AniKiTe</title>
    <link rel="stylesheet" href="<?= $escape($baseUrl . 'assets/css/app.css') ?>">
</head>
<body class="login-page">
    <main class="login-main">
        <p class="login-brand">AniKiTe · Maison d'antiquités</p>
        <h1>Créer un compte</h1>
        <p>Inscrivez-vous pour découvrir et commander des pièces d’époque.</p>

        <?php if (is_string($error) && $error !== ''): ?>
            <p class="login-error" role="alert"><?= $escape($error) ?></p>
        <?php endif; ?>

        <form class="login-form" action="<?= $escape($baseUrl . 'inscription') ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <p>
                <label for="first-name">Prénom</label><br>
                <input id="first-name" name="prenom" type="text" autocomplete="given-name"
                       maxlength="100" value="<?= $escape($formData['prenom']) ?>" required>
            </p>
            <p>
                <label for="last-name">Nom</label><br>
                <input id="last-name" name="nom" type="text" autocomplete="family-name"
                       maxlength="100" value="<?= $escape($formData['nom']) ?>" required>
            </p>
            <p>
                <label for="registration-email">Adresse email</label><br>
                <input id="registration-email" name="email" type="email" autocomplete="email"
                       maxlength="254" value="<?= $escape($formData['email']) ?>" required>
            </p>
            <p>
                <label for="registration-password">Mot de passe</label><br>
                <input id="registration-password" name="password" type="password" autocomplete="new-password"
                       minlength="8" required>
            </p>
            <p>
                <label for="password-confirmation">Confirmer le mot de passe</label><br>
                <input id="password-confirmation" name="password_confirmation" type="password"
                       autocomplete="new-password" minlength="8" required>
            </p>
            <button type="submit">Créer mon compte</button>
        </form>

        <p class="login-register-link">Vous avez déjà un compte ? <a href="<?= $escape($baseUrl . 'login') ?>">Se connecter</a></p>
    </main>
</body>
</html>
