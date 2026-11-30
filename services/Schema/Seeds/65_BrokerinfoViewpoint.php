<?php
/** 65_BrokerinfoViewpoint.php — /brokerinfo/viewpoint: where the Viewpoint analytics service is, for a project's viewpoint plugin. */
echo '  authcontrol: brokerinfo::viewpoint => ' . \app\PermissionCache::seedRule('brokerinfo', 'viewpoint', 101, 'Where the Viewpoint analytics service is, for a project (self-authenticating: broker key)') . "\n";
