<?php
/** @var list<array{label:string,url:?string}> $breadcrumbs */
/** @var \Closure(string): string $escape */
if ($breadcrumbs !== []):
    ?>
    <nav class="breadcrumb" aria-label="Fil d’Ariane">
        <ol>
            <?php foreach ($breadcrumbs as $item): ?>
                <li>
                    <?php if ($item['url'] !== null): ?>
                        <a href="<?= $escape($item['url']) ?>"><?= $escape($item['label']) ?></a>
                    <?php else: ?>
                        <span aria-current="page"><?= $escape($item['label']) ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </nav>
<?php endif; ?>
