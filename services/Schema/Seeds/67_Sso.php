<?php
/**
 * 67_Sso.php — the two addresses auth.tiknix.com calls (controls/Sso.php, lib/TiknixAuth.php).
 *
 *   ssoseen   the id of each signed request already used, so none works twice
 *   sso::*    public: both prove themselves with a token auth.tiknix.com signs, not with a session
 */

use \RedBeanPHP\R;

if (!$_tableCheck('ssoseen')) {
    $s = R::dispense('ssoseen');
    $s->jti        = str_repeat('x', 64);
    $s->expires_at = 2147483647;
    R::store($s);
    $_defer($s);
    R::exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_ssoseen_jti ON ssoseen (jti)');
}

echo '  authcontrol: sso::* => ' . \app\PermissionCache::seedRule('sso', '*', 101, 'Requests signed by auth.tiknix.com: login check and sign-in after an unblock (public)') . "\n";
