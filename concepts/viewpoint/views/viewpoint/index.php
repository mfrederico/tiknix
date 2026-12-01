<?php
/**
 * This site's numbers (Viewpoint::index). The service's summary: totals, pages, entries, exits, events.
 * @var string $host @var string $range @var array $ranges @var array $r @var bool $asking
 */
// ui: hand-made — the range chips and the figure row are not a list, a form or a record
use app\Ui;

$s = $r['summary'];
echo '<style>.ui-chip.active { background: var(--bs-primary); color: #fff; border-color: var(--bs-primary); }</style>';
$secs = fn($v) => $v >= 60 ? floor($v / 60) . 'm ' . str_pad((string) round(fmod($v, 60)), 2, '0', STR_PAD_LEFT) . 's' : round($v, 1) . 's';
?>
<?= Ui::page(['title' => 'Viewpoint', 'lead' => 'What visitors to ' . $host . ' read, how far they scroll, where they click and where they leave.',
    'primary' => ['label' => 'See where people click', 'url' => '/viewpoint/heat?range=' . $range, 'icon' => 'fire'],
    'more' => [['label' => 'Change what is recorded', 'url' => '/viewpoint/settings', 'icon' => 'sliders']]]) ?>

<?php if (!$asking): ?>
<?= Ui::notice(['tone' => 'warning', 'title' => 'Nobody is being recorded yet.',
    'text' => 'Viewpoint only records visitors who said yes to Statistics, and this site is not asking yet: its cookie consent is only watching. Switch it to asking, and visitors who agree start to appear here.',
    'action' => ['label' => 'Cookie consent', 'url' => '/consent']]) ?>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Range">
  <?php foreach ($ranges as $k => $label): ?>
    <a class="ui-chip<?= $k === $range ? ' active' : '' ?>" href="/viewpoint?range=<?= $k ?>"<?= $k === $range ? ' aria-current="true"' : '' ?>><?= htmlspecialchars($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
      ['Visits', number_format((int) $s['sessions'])],
      ['Pages viewed', number_format((int) $s['views'])],
      ['Pages per visit', (string) $s['pages_per_session']],
      ['Time on a page', $secs((float) $s['avg_active_s'])],
      ['Left after one page', $s['bounce_rate'] . '%'],
      ['Clicks', number_format((int) $s['clicks'])],
  ] as [$label, $value]): ?>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="ui-stat"><div class="ui-stat-label"><?= htmlspecialchars($label) ?></div><div class="ui-stat-value"><?= htmlspecialchars($value) ?></div></div>
  </div>
  <?php endforeach; ?>
</div>

<?= Ui::table(['title' => 'Pages', 'rows' => $r['pages'], 'count' => 'page',
    'columns' => [
        ['label' => 'Page', 'value' => 'path', 'url' => fn($p) => '/viewpoint/heat?' . http_build_query(['path' => $p['path'], 'range' => $range])],
        ['label' => 'Views', 'value' => 'views', 'as' => 'number'],
        ['label' => 'Time on page', 'value' => fn($p) => $secs((float) $p['avg_active_s'])],
        ['label' => 'Scrolled', 'value' => fn($p) => $p['avg_scroll'] . '%', 'quiet' => true],
        ['label' => 'Clicks', 'value' => 'clicks', 'as' => 'number', 'quiet' => true],
        ['label' => 'Came in here', 'value' => 'entries', 'as' => 'number', 'quiet' => true],
        ['label' => 'Left here', 'value' => 'exits', 'as' => 'number', 'quiet' => true],
    ],
    'empty' => ['title' => 'No pages viewed in this range', 'text' => $asking ? 'Pages appear here once visitors who said yes to Statistics open them.' : 'Nobody is recorded until this site\'s cookie consent asks visitors.']]) ?>

<div class="row g-3">
  <div class="col-lg-6">
    <?= Ui::table(['title' => 'Where visits begin', 'rows' => $r['entries'], 'count' => 'page',
        'columns' => [['label' => 'Page', 'value' => 'path'], ['label' => 'Visits began here', 'value' => 'entries', 'as' => 'number']],
        'empty' => ['title' => 'No visits yet', 'text' => 'The first page of each visit is counted here.']]) ?>
  </div>
  <div class="col-lg-6">
    <?= Ui::table(['title' => 'Where visits end', 'rows' => $r['exits'], 'count' => 'page',
        'columns' => [['label' => 'Page', 'value' => 'path'], ['label' => 'Visits ended here', 'value' => 'exits', 'as' => 'number']],
        'empty' => ['title' => 'No visits yet', 'text' => 'The last page of each visit is counted here.']]) ?>
  </div>
</div>

<?= Ui::table(['title' => 'Events', 'rows' => $r['events'], 'count' => 'event',
    'columns' => [['label' => 'Event', 'value' => 'name'], ['label' => 'Times', 'value' => 'count', 'as' => 'number'],
                  ['label' => 'Visits with it', 'value' => 'sessions', 'as' => 'number']],
    'empty' => ['title' => 'No events in this range', 'text' => 'Link and button clicks, form sends and scroll depth appear here, and the site\'s own: Viewpoint.track(\'signup\') in a page, or data-vp-event="name" on a link.']]) ?>

<?php if ($s['sessions_from']): ?>
<p class="small text-body-secondary mt-2">Visits, pages per visit and "left after one page" cover visits from <?= htmlspecialchars(date('j M Y', strtotime((string) $s['sessions_from']))) ?>: older visits are kept only as hourly totals.</p>
<?php endif; ?>
