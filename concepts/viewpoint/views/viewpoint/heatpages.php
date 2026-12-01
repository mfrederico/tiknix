<?php
/**
 * This site's pages with clicks or movement to draw (Viewpoint::heat without a path).
 * @var string $host @var string $range @var array $ranges @var array $pages
 */
// ui: hand-made — the range chips
use app\Ui;
?>
<style>.ui-chip.active { background: var(--bs-primary); color: #fff; border-color: var(--bs-primary); }</style>
<?= Ui::page(['title' => 'Heat maps', 'lead' => 'Pick a page to see where people click, where the pointer goes, which elements get used and how far down people read.',
    'back' => ['label' => 'Viewpoint', 'url' => '/viewpoint']]) ?>

<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Range">
  <?php foreach ($ranges as $k => $label): ?>
    <a class="ui-chip<?= $k === $range ? ' active' : '' ?>" href="/viewpoint/heat?range=<?= $k ?>"<?= $k === $range ? ' aria-current="true"' : '' ?>><?= htmlspecialchars($label) ?></a>
  <?php endforeach; ?>
</div>

<?= Ui::table(['title' => 'Pages', 'rows' => $pages, 'count' => 'page',
    'columns' => [
        ['label' => 'Page', 'value' => 'path', 'url' => fn($p) => '/viewpoint/heat?' . http_build_query(['path' => $p['path'], 'range' => $range])],
        ['label' => 'Views', 'value' => 'views', 'as' => 'number'],
        ['label' => 'Clicks', 'value' => 'clicks', 'as' => 'number'],
        ['label' => 'Pointer paths', 'value' => 'moves', 'as' => 'number', 'quiet' => true],
    ],
    'actions' => fn($p) => [['label' => 'Heat map', 'url' => '/viewpoint/heat?' . http_build_query(['path' => $p['path'], 'range' => $range]), 'icon' => 'fire']],
    'empty' => ['title' => 'Nothing to draw yet', 'text' => 'Heat maps appear once visitors who said yes to Statistics have clicked or moved around this site. They cover the days Viewpoint keeps every event (Settings).']]) ?>
