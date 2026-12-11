<?php
/** @var string $baseUrl */
/** @var list<array<string,mixed>> $entries */
/** @var list<array<string,mixed>> $users */
/** @var array<string,string> $actions */
/** @var array{action:string,userId:?int,fromDate:string,toDate:string} $filters */
/** @var int $total */
/** @var int $page */
/** @var int $pageCount */
$pageTitle = 'Journal des actions sensibles';
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$entries = is_array($entries ?? null) ? $entries : [];
$users = is_array($users ?? null) ? $users : [];
$actions = is_array($actions ?? null) ? $actions : [];
$filters = is_array($filters ?? null) ? $filters : [
    'action' => '',
    'userId' => null,
    'fromDate' => '',
    'toDate' => '',
];
$page = max(1, (int) ($page ?? 1));
$pageCount = max(1, (int) ($pageCount ?? 1));
$total = max(0, (int) ($total ?? 0));
$query = [
    'action' => $filters['action'],
    'user_id' => $filters['userId'],
    'from' => $filters['fromDate'],
    'to' => $filters['toDate'],
];
$paginationUrl = static function (int $targetPage) use ($baseUrl, $query): string {
    $query['page'] = $targetPage;
    return $baseUrl . 'admin/journal?' . http_build_query($query);
};
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Administration · traçabilité</p>
        <h1>Journal des actions sensibles</h1>
        <p>Les mots de passe, jetons et données d’authentification ne sont jamais enregistrés.</p>
    </div>
    <a class="button button-secondary" href="<?= $escape($baseUrl) ?>admin">Retour à l’administration</a>
</section>

<section class="panel">
    <div class="panel-body">
        <form class="filter-form audit-filter" action="<?= $escape($baseUrl) ?>admin/journal" method="get">
            <div class="field">
                <label for="filter-action">Action</label>
                <select id="filter-action" name="action">
                    <option value="">Toutes les actions</option>
                    <?php foreach ($actions as $value => $label): ?>
                        <option value="<?= $escape($value) ?>"<?= $filters['action'] === $value ? ' selected' : '' ?>>
                            <?= $escape($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="filter-user">Utilisateur</label>
                <select id="filter-user" name="user_id">
                    <option value="">Tous les utilisateurs</option>
                    <?php foreach ($users as $user): ?>
                        <?php if (!is_array($user)) { continue; } ?>
                        <?php $userId = (int) ($user['id'] ?? 0); ?>
                        <option value="<?= $userId ?>"<?= $filters['userId'] === $userId ? ' selected' : '' ?>>
                            <?= $escape(trim((string) ($user['prenom'] ?? '') . ' ' . (string) ($user['nom'] ?? ''))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="filter-from">Du</label>
                <input id="filter-from" type="date" name="from" value="<?= $escape($filters['fromDate']) ?>">
            </div>
            <div class="field">
                <label for="filter-to">Au</label>
                <input id="filter-to" type="date" name="to" value="<?= $escape($filters['toDate']) ?>">
            </div>
            <button class="button" type="submit">Filtrer</button>
            <a class="button button-secondary" href="<?= $escape($baseUrl) ?>admin/journal">Réinitialiser</a>
        </form>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <h2><?= $escape($total) ?> action<?= $total > 1 ? 's' : '' ?> enregistrée<?= $total > 1 ? 's' : '' ?></h2>
        <?php if ($total > 0): ?><span class="subheading">Page <?= $escape($page) ?> sur <?= $escape($pageCount) ?></span><?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="data-table audit-table">
            <thead><tr><th>Date</th><th>Action</th><th>Initiateur</th><th>Utilisateur concerné</th><th>Détail</th></tr></thead>
            <tbody>
                <?php if ($entries === []): ?>
                    <tr><td colspan="5" class="subheading">Aucune donnée à afficher pour ces filtres.</td></tr>
                <?php else: ?>
                    <?php foreach ($entries as $entry): ?>
                        <?php
                        $action = (string) ($entry['action'] ?? '');
                        $targetName = $entry['target_name'] ?? null;
                        if ($action === 'role_changed') {
                            $detail = (string) ($entry['old_role'] ?? '') . ' → ' . (string) ($entry['new_role'] ?? '');
                        } elseif ($action === 'product_deleted' || $action === 'product_archived') {
                            $detail = (string) ($entry['product_name'] ?? 'Produit supprimé');
                        } else {
                            $detail = $targetName !== null && $targetName !== ''
                                ? 'Compte reconnu'
                                : 'Compte non identifié';
                        }
                        $actorName = $entry['actor_name'] ?? null;
                        ?>
                        <tr>
                            <td class="mono"><?= $escape($entry['created_at'] ?? '') ?></td>
                            <td><?= $escape($actions[$action] ?? $action) ?></td>
                            <td><?= $escape(is_string($actorName) && $actorName !== '' ? $actorName : 'Non authentifié') ?></td>
                            <td><?= $escape(is_string($targetName) && $targetName !== '' ? $targetName : '—') ?></td>
                            <td><?= $escape($detail) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pageCount > 1): ?>
        <nav class="pagination" aria-label="Pagination du journal">
            <?php if ($page > 1): ?>
                <a class="button button-secondary" href="<?= $escape($paginationUrl($page - 1)) ?>">Précédent</a>
            <?php endif; ?>
            <span>Page <?= $escape($page) ?> / <?= $escape($pageCount) ?></span>
            <?php if ($page < $pageCount): ?>
                <a class="button button-secondary" href="<?= $escape($paginationUrl($page + 1)) ?>">Suivant</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
