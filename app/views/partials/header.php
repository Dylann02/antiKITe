<?php

/**
 * @var string $baseUrl
 * @var string $csrfToken
 * @var string $currentPage
 * @var string $pageTitle
 * @var mixed $authUser
 * @var list<array{label:string,url:?string}> $breadcrumbs
 */
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$breadcrumbs = is_array($breadcrumbs ?? null) ? $breadcrumbs : [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $escape($pageTitle) ?> — AniKiTe</title>
    <link rel="stylesheet" href="<?= $escape($baseUrl . 'assets/css/app.css') ?>">
</head>
<body>
    <header class="topbar">
        <a class="brand" href="<?= $escape($baseUrl . 'catalogue') ?>">
            <strong>AniKiTe</strong>
            <small>REGISTRE D'ANTIQUITÉS</small>
        </a>
        <?php if (is_array($authUser)): ?>
            <nav aria-label="Navigation principale">
                <a class="nav-link" href="<?= $escape($baseUrl . 'catalogue') ?>"<?= $currentPage === 'catalogue' ? ' aria-current="page"' : '' ?>>Catalogue</a>
                <?php if (($authUser['role'] ?? null) === 'utilisateur'): ?>
                    <a class="nav-link" href="<?= $escape($baseUrl . 'panier') ?>"<?= $currentPage === 'panier' ? ' aria-current="page"' : '' ?>>Panier</a>
                <?php endif; ?>
                <?php if (($authUser['role'] ?? null) === 'gestionnaire'): ?>
                    <a class="nav-link" href="<?= $escape($baseUrl . 'gestionnaire') ?>"<?= $currentPage === 'gestionnaire' ? ' aria-current="page"' : '' ?>>Gestionnaire</a>
                <?php endif; ?>
                <?php if (($authUser['role'] ?? null) === 'admin'): ?>
                    <a class="nav-link" href="<?= $escape($baseUrl . 'admin') ?>"<?= in_array($currentPage, ['admin', 'admin-order'], true) ? ' aria-current="page"' : '' ?>>Admin</a>
                    <a class="nav-link" href="<?= $escape($baseUrl . 'admin/journal') ?>"<?= $currentPage === 'journal' ? ' aria-current="page"' : '' ?>>Journal</a>
                <?php endif; ?>
            </nav>
            <div class="account">
                <span class="role-label"><?= $escape(strtoupper((string) ($authUser['role'] ?? ''))) ?></span>
                <?php if (($authUser['role'] ?? null) === 'utilisateur'): ?>
                    <a class="account-name" href="<?= $escape($baseUrl . 'profil') ?>">
                        <?= $escape((string) ($authUser['name'] ?? '')) ?>
                    </a>
                <?php else: ?>
                    <span class="account-name"><?= $escape((string) ($authUser['name'] ?? '')) ?></span>
                <?php endif; ?>
                <form class="logout-form" action="<?= $escape($baseUrl . 'logout') ?>" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button class="logout-button" type="submit">Quitter</button>
                </form>
            </div>
        <?php endif; ?>
    </header>
    <main>
        <?php require __DIR__ . '/breadcrumb.php'; ?>
