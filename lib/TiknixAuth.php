<?php
namespace app;

use Tiknix\Auth\Client;
use Tiknix\Auth\Config;

/**
 * This site's side of auth.tiknix.com (the `tiknix/auth-client` package), for controls/Sso.php.
 *
 * auth.tiknix.com is a separate site. It is the one place a person our firewall has blocked can still
 * reach, so it asks US whether a login is right and then sends the person here signed in. Each of its
 * requests carries a token it signs; client()->providerRequest() checks one against its published keys.
 * No secret is shared for that, which is why none is configured here.
 *
 * conf/config.ini:
 *   [tiknixauth]
 *   issuer    = "https://auth.tiknix.com"
 *   client_id = "app_…"        ; this site's id there (its Applications page)
 *
 * The contract is auth.tiknix's docs/core-integration.md.
 */
class TiknixAuth {

    /** Is the connection configured at all? False is a legitimate state: the routes then do not exist. */
    public static function isConfigured(): bool {
        return (string) \Flight::get('tiknixauth.client_id') !== '' && (string) \Flight::get('tiknixauth.issuer') !== '';
    }

    public static function client(): Client {
        if (!self::isConfigured()) throw new \RuntimeException('TiknixAuth: [tiknixauth] issuer and client_id are not set in conf/config.ini.');
        $cache = Paths::root() . '/cache/tiknix-auth';
        if (!is_dir($cache) && !mkdir($cache, 0700, true)) throw new \RuntimeException("TiknixAuth: cannot create {$cache}.");
        $base = rtrim((string) \Flight::get('app.baseurl'), '/');
        // No secret: only requests the provider signs are checked here. "Sign in with Tiknix" would need one.
        return new Client(new Config((string) \Flight::get('tiknixauth.issuer'), (string) \Flight::get('tiknixauth.client_id'), '', $base . '/sso/callback', $cache));
    }

    /**
     * Use a provider request's id, once. False when it was used before: the request is a replay.
     * Rows are kept a few minutes (a token lasts one); the unique index is what makes two at once safe.
     */
    public static function firstUse(string $jti, int $exp): bool {
        if (!preg_match('/^[0-9a-f]{16,64}$/', $jti)) return false;
        Bean::exec('DELETE FROM ssoseen WHERE expires_at < ?', [time() - 300]);
        if (Bean::count('ssoseen', 'jti = ?', [$jti]) > 0) return false;
        $row = Bean::dispense('ssoseen');
        $row->jti = $jti;
        $row->expiresAt = $exp;
        try { Bean::store($row); } catch (\Throwable $e) {
            if (Bean::count('ssoseen', 'jti = ?', [$jti]) > 0) return false;      // the other request won
            throw $e;
        }
        return true;
    }
}
