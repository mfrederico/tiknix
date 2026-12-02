<?php
$__q = $tool === 'googleanalytics' ? '' : '?for=' . $tool;
echo \app\Ui::page(['title' => $title, 'lead' => $spec['lead'],
    'more' => array_merge($accountUrl !== '' ? [['label' => 'Open ' . $title, 'url' => $accountUrl, 'icon' => 'box-arrow-up-right']] : [],
        $connected ? [['label' => 'Turn it off', 'post' => '/siteanalytics/off' . $__q, 'confirm' => $spec['off']]] : [])]);
if (!$plugin) echo \app\Ui::notice(['tone' => 'danger', 'title' => "The {$title} plugin is off.", 'text' => 'Nothing is sent without it.', 'action' => ['label' => 'Plugins', 'url' => '/admin/concepts?show=' . $tool]]);
elseif ($connected && !$asking) echo \app\Ui::notice(['tone' => 'warning', 'title' => 'Not running yet.', 'text' => "It waits for a yes to {$spec['group']}, and until this site asks, nobody can say yes.", 'action' => ['label' => 'Cookie consent', 'url' => '/consent']]);
elseif ($connected) echo \app\Ui::notice(['tone' => 'success', 'title' => 'Running.', 'text' => $spec['running']]);
echo \app\Ui::form(['action' => '/siteanalytics' . $__q, 'submit' => 'Save', 'values' => [$field['name'] => $id], 'problems' => $problems,
    'fields' => [['name' => $field['name'], 'label' => $field['label'], 'required' => true, 'placeholder' => $field['placeholder'] ?? '', 'help' => $field['help'] ?? '']]]);
