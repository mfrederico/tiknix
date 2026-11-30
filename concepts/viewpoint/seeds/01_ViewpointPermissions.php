<?php
/**
 * 01_ViewpointPermissions.php — the Viewpoint page (its numbers and its settings) is for admins. seedRule() corrects a row
 * the framework invented at the ADMIN default and never overrules one a person set; the result is printed ('kept' means
 * somebody's deliberate rule won).
 */
use app\PermissionCache;

echo '  authcontrol: viewpoint::* => ' . PermissionCache::seedRule('viewpoint', '*', 50, 'Viewpoint: this site\'s page analytics and their settings (admins)') . "\n";
