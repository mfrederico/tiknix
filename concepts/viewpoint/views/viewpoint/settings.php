<?php
/**
 * What Viewpoint records on this site (Viewpoint::settings).
 * @var string $host @var array $kinds @var array $values @var array $problems @var string $snippet
 */
use app\Ui;

$fields = [];
foreach ($kinds as $k => [$label, $help]) $fields[] = ['name' => 'kind_' . $k, 'label' => $label, 'type' => 'switch', 'help' => $help, 'section' => 'What is recorded'];
$fields[] = ['name' => 'move_ms', 'label' => 'Pointer sample, in milliseconds', 'type' => 'number', 'min' => 50, 'max' => 1000, 'step' => 10, 'width' => 6,
             'help' => '100 = ten points a second. Higher is less data, a rougher path.', 'section' => 'How much', 'more' => true];
$fields[] = ['name' => 'retention_days', 'label' => 'Keep every event for, in days', 'type' => 'number', 'min' => 1, 'max' => 365, 'width' => 6,
             'help' => 'After that only hourly totals remain.', 'section' => 'How much', 'more' => true];
$fields[] = ['name' => 'exclude', 'label' => 'Pages never recorded', 'type' => 'textarea', 'rows' => 3, 'placeholder' => "/admin\n/account",
             'help' => 'One path a line; everything under it is left out too.', 'section' => 'How much', 'more' => true];
?>
<?= Ui::page(['title' => 'What Viewpoint records', 'lead' => 'For ' . $host . '. Only visitors who said yes to Statistics are recorded, and admins never are.',
    'back' => ['label' => 'Viewpoint', 'url' => '/viewpoint']]) ?>
<?php if (!empty($problems['_'])): ?>
<?= Ui::notice(['tone' => 'danger', 'title' => 'Not saved.', 'text' => $problems['_']]) ?>
<?php endif; ?>
<?= Ui::form(['action' => '/viewpoint/settings', 'submit' => 'Save what is recorded', 'cancel' => '/viewpoint',
    'values' => $values, 'problems' => array_diff_key($problems, ['_' => 1]), 'fields' => $fields]) ?>
