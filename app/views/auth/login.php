<?php

/**
 * @var string $baseUrl
 * @var mixed $authUser
 * @var string $csrfToken
 * @var string|null $error
 * @var string $email
 * @var bool $showDemoCredentials
 */
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — AniKiTe</title>
    <link rel="stylesheet" href="<?= $escape($baseUrl . 'assets/css/app.css') ?>">
</head>
<body class="login-page">
    <main class="login-main">
        <p class="login-brand">AniKiTe · Maison d'antiquités</p>
        <h1>Connexion</h1>
        <p>Connectez-vous avec votre adresse email et votre mot de passe.</p>

        <?php if (is_string($error) && $error !== ''): ?>
            <p class="login-error" role="alert"><?= $escape($error) ?></p>
        <?php endif; ?>

        <form class="login-form" action="<?= $escape($baseUrl . 'login') ?>" method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">

            <p>
                <label for="email">Adresse email</label><br>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="<?= $escape($email) ?>"
                    autocomplete="username"
                    required
                >
            </p>
            <p>
                <label for="password">Mot de passe</label><br>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                >
            </p>
            <button type="submit">Se connecter</button>
        </form>

        <p class="login-register-link">Pas encore de compte ? <a href="<?= $escape($baseUrl . 'inscription') ?>">Créer un compte utilisateur</a></p>

        <?php if (is_array($authUser)): ?>
            <form class="login-logout" action="<?= $escape($baseUrl . 'logout') ?>" method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <button class="button button-secondary" type="submit">Déconnexion</button>
            </form>
        <?php endif; ?>

        <?php if ($showDemoCredentials): ?>
            <section class="login-demo-accounts" aria-labelledby="login-demo-title">
                <h2 id="login-demo-title">Comptes de démonstration</h2>
                <dl class="login-demo-list">
                    <div><dt>Visiteur</dt><dd>visiteur@example.test</dd></div>
                    <div><dt>Utilisateur</dt><dd>utilisateur@example.test</dd></div>
                    <div><dt>Gestionnaire</dt><dd>gestionnaire@example.test</dd></div>
                    <div><dt>Administrateur</dt><dd>admin@example.test</dd></div>
                </dl>
                <p class="login-demo-password">Mot de passe pour chaque compte : <code>test</code></p>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
