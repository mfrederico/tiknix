<?php
/**
 * One page's heat map (Viewpoint::heat): this site's page in a frame at the width most visitors of the device class had,
 * the heat the service drew laid over it, the elements people click, and how far down they read. The same picture as on
 * a member's own Viewpoint page: both come from the service's Heat::map.
 * @var string $host @var string $range @var array $ranges @var array $h @var string $layer @var callable $link
 */
// ui: hand-made — a heat map over a framed page, with its switches, is not a list, a form or a record
use app\Ui;

$png = $layer === 'moves' ? $h['move_png'] : $h['click_png'];
$deviceLabel = ['desktop' => 'Desktop', 'tablet' => 'Tablet', 'mobile' => 'Phone'];
$overlayH = (int) ceil($h['doc_h'] / $h['row_px']) * $h['row_px'];
$frameW = (int) $h['frame_w'];
$docH = (int) $h['doc_h'];
?>
<?= Ui::page(['title' => $h['path'], 'eyebrow' => 'Heat map',
    'lead' => number_format($h['views']) . ($h['views'] === 1 ? ' view and ' : ' views and ') . number_format($h['clicks']) . ($h['clicks'] === 1 ? ' click' : ' clicks') . ' on ' . strtolower($deviceLabel[$h['device']]) . ' in this range.',
    'back' => ['label' => 'All pages', 'url' => '/viewpoint/heat?range=' . $range]]) ?>

<div class="d-flex flex-wrap gap-3 mb-3 align-items-center">
  <div class="d-flex flex-wrap gap-2" role="group" aria-label="What to show">
    <a class="ui-chip<?= $layer === 'clicks' ? ' active' : '' ?>" href="<?= htmlspecialchars($link(['layer' => 'clicks'])) ?>"><i class="bi bi-hand-index"></i> Clicks</a>
    <a class="ui-chip<?= $layer === 'moves' ? ' active' : '' ?>" href="<?= htmlspecialchars($link(['layer' => 'moves'])) ?>"><i class="bi bi-cursor"></i> Pointer movement</a>
  </div>
  <div class="d-flex flex-wrap gap-2" role="group" aria-label="Device">
    <?php foreach ($deviceLabel as $d => $label): ?>
      <a class="ui-chip<?= $d === $h['device'] ? ' active' : '' ?>" href="<?= htmlspecialchars($link(['device' => $d])) ?>"><?= $label ?> <span class="opacity-75">(<?= (int) $h['devices'][$d] ?>)</span></a>
    <?php endforeach; ?>
  </div>
  <div class="d-flex flex-wrap gap-2" role="group" aria-label="Range">
    <?php foreach ($ranges as $k => $label): ?>
      <a class="ui-chip<?= $k === $range ? ' active' : '' ?>" href="<?= htmlspecialchars($link(['range' => $k])) ?>"><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($png === ''): ?>
<?= Ui::notice(['tone' => 'info', 'title' => $layer === 'moves' ? 'No pointer movement on this page for this device and range.' : 'No clicks on this page for this device and range.',
    'text' => 'Try another device or a longer range. Pointer movement is recorded on desktops only (touch screens have no pointer).']) ?>
<?php endif; ?>

<div class="ui-panel mb-4">
  <div class="ui-panel-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span class="small text-body-secondary">The page as it is now, <?= $frameW ?> px wide, with what visitors did drawn over it. Blue is a little, red is a lot.</span>
    <label class="form-check form-switch small mb-0"><input class="form-check-input" type="checkbox" id="vp-hide-page"> Hide the page</label>
  </div>
  <div class="vp-heat" id="vp-heat" data-w="<?= $frameW ?>" data-h="<?= $docH ?>">
    <div class="vp-heat-stage" style="width:<?= $frameW ?>px;height:<?= $docH ?>px">
      <iframe src="<?= htmlspecialchars($h['path']) ?>" title="The page" loading="lazy" scrolling="no" tabindex="-1" sandbox="allow-scripts allow-same-origin"
              style="width:<?= $frameW ?>px;height:<?= $docH ?>px"></iframe>
      <?php if ($png !== ''): ?>
      <img class="vp-heat-layer" alt="" src="data:image/png;base64,<?= $png ?>" style="height:<?= $overlayH ?>px">
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <?= Ui::table(['title' => 'What people click on this page', 'rows' => $h['elements'], 'count' => 'element',
        'columns' => [
            ['label' => 'Element', 'value' => 'label', 'sub' => fn($e) => $e['label'] !== $e['selector'] ? $e['selector'] : ''],
            ['label' => 'Clicks', 'value' => 'clicks', 'as' => 'number'],
            ['label' => 'Visits that clicked it', 'value' => fn($e) => $e['share'] . '%'],
            ['label' => 'How far down', 'value' => fn($e) => $docH > 0 ? (int) round(min(100, $e['y'] / $docH * 100)) . '%' : '—', 'quiet' => true],
        ],
        'empty' => ['title' => 'No clicks here yet', 'text' => 'Each link, button and named element people click is listed here, most used first. Name an element with data-vp-event="name" to see it by that name.']]) ?>
  </div>
  <div class="col-lg-4">
    <div class="ui-panel">
      <div class="ui-panel-header"><h2 class="h6 mb-0">How far down people read</h2></div>
      <div class="ui-panel-body">
        <?php if ((int) $h['scroll']['views'] === 0): ?>
          <p class="small text-body-secondary mb-0">No views of this page on this device in this range.</p>
        <?php else: foreach ($h['scroll']['reach'] as $mark => $pct): ?>
          <div class="mb-2">
            <div class="d-flex justify-content-between small"><span><?= (int) $mark === 100 ? 'The very end' : $mark . '% down' ?></span><span class="fw-semibold"><?= $pct ?>%</span></div>
            <div class="progress" style="height:.5rem" role="progressbar" aria-label="<?= $mark ?>% down" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
          </div>
        <?php endforeach; ?>
          <p class="small text-body-secondary mb-0 mt-3">Of <?= number_format($h['scroll']['views']) ?> views. On average people got <?= (int) $h['scroll']['avg'] ?>% of the way down: put what matters above that.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<style>
  .vp-heat { position: relative; overflow: hidden auto; max-height: 1600px; background: var(--bs-tertiary-bg); }
  .vp-heat-stage { position: relative; transform-origin: 0 0; }
  .vp-heat-stage iframe { border: 0; display: block; pointer-events: none; background: #fff; }
  .vp-heat-layer { position: absolute; left: 0; top: 0; width: 100%; filter: blur(6px); pointer-events: none; }
  .vp-heat.page-hidden iframe { visibility: hidden; }
  .ui-chip.active { background: var(--bs-primary); color: #fff; border-color: var(--bs-primary); }
</style>
<script>
(function () {
  var box = document.getElementById('vp-heat'); if (!box) return;
  var stage = box.firstElementChild, w = +box.dataset.w, hgt = +box.dataset.h;
  function fit() {
    var s = Math.min(1, box.clientWidth / w);
    stage.style.transform = 'scale(' + s + ')';
    box.style.height = Math.min(1600, Math.ceil(hgt * s)) + 'px';
  }
  fit(); window.addEventListener('resize', fit);
  document.getElementById('vp-hide-page').addEventListener('change', function () { box.classList.toggle('page-hidden', this.checked); });
  // The framed page is this site's own, so the cookie question would sit over it: it is a picture here, not a visit.
  var frame = box.querySelector('iframe');
  frame.addEventListener('load', function () {
    try { var d = frame.contentDocument, st = d.createElement('style'); st.textContent = '#tcConsent{display:none!important}'; d.head.appendChild(st); } catch (e) {}
  });
})();
</script>
