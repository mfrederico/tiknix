<?php
/**
 * 66_ConnectorRouteSite.php — which DOMAIN of the project a routed company (QuickBooks) was connected on. Each domain of an
 * app keeps its own connections, so a company connected on mattsbreadstore.com must have its change notices delivered
 * there, not to the app's main domain (which would answer "not mine" and get the route forgotten, and with it the
 * company's renewals). '' = the main domain: every route recorded before this column was made there.
 */
$cols = \app\Bean::inspect('connectorroute');
if ($cols && !array_key_exists('site', $cols)) \app\Bean::exec("ALTER TABLE connectorroute ADD COLUMN site TEXT NOT NULL DEFAULT ''");
echo "  connectorroute.site: " . (array_key_exists('site', \app\Bean::inspect('connectorroute')) ? 'present' : 'MISSING') . "\n";
