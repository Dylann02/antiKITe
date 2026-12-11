<?php
/** @var string $baseUrl */
/** @var array{id:int,reference:string,status:string,total:float,date:string,customer:string,city:string,manager:string} $order */
/** @var list<array{id:int,ancien_statut:?string,nouveau_statut:string,user_id:?int,user_name:?string,date_changement:string}> $statusHistory */
$pageTitle = 'Détail de commande ' . $order['reference'];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$statusHistory = is_array($statusHistory ?? null) ? $statusHistory : [];
$money = number_format((float) $order['total'], 2, ',', ' ') . ' €';
require __DIR__ . '/../partials/header.php';
?>
<section class="page-heading">
    <div>
        <p class="eyebrow">Administration · commandes</p>
        <h1>Détail <?= $escape($order['reference']) ?></h1>
    </div>
    <a class="button button-secondary" href="<?= $escape($baseUrl) ?>admin">Retour au tableau de bord</a>
</section>

<section class="panel order-summary">
    <div class="panel-heading"><h2>Résumé de la commande</h2></div>
    <dl class="order-summary-grid">
        <div><dt>Client</dt><dd><?= $escape($order['customer'] !== '' ? $order['customer'] : 'Client inconnu') ?></dd></div>
        <div><dt>Statut actuel</dt><dd><?= $escape($order['status']) ?></dd></div>
        <div><dt>Date de commande</dt><dd><?= $escape($order['date']) ?></dd></div>
        <div><dt>Ville de livraison</dt><dd><?= $escape($order['city'] !== '' ? $order['city'] : '—') ?></dd></div>
        <div><dt>Gestionnaire</dt><dd><?= $escape($order['manager'] !== '' ? $order['manager'] : '—') ?></dd></div>
        <div><dt>Total</dt><dd><?= $escape($money) ?></dd></div>
    </dl>
</section>

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Historique des statuts</h2>
            <p class="subheading">Événements affichés du plus ancien au plus récent.</p>
        </div>
    </div>
    <div class="panel-body">
        <?php if ($statusHistory === []): ?>
            <p class="subheading">Aucun historique enregistré pour cette commande.</p>
        <?php else: ?>
            <ol class="status-timeline">
                <?php foreach ($statusHistory as $event): ?>
                    <?php
                    $oldStatus = $event['ancien_statut'];
                    $description = $oldStatus === null
                        ? 'Commande créée · ' . $event['nouveau_statut']
                        : $oldStatus . ' → ' . $event['nouveau_statut'];
                    ?>
                    <li class="status-timeline-entry">
                        <span class="status-timeline-marker" aria-hidden="true"></span>
                        <div>
                            <strong><?= $escape($description) ?></strong>
                            <p>
                                <?= $escape($event['date_changement']) ?>
                                · <?= $escape($event['user_name'] !== null && $event['user_name'] !== ''
                                    ? $event['user_name']
                                    : 'Utilisateur indisponible') ?>
                            </p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
