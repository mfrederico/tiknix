<?php
namespace app\concepts\viewpoint;

use app\concepts\consent\{Choice, Guard, Settings};

/**
 * Tracker — the Viewpoint tag on this site's pages (concept.json "boot"), and the admin menu's way to the page.
 *
 * The tag goes on a page only when every one of these holds:
 *   - this site has a Viewpoint key (the setting viewpoint_site_key, made the first time an admin opens /viewpoint;
 *     each domain of the app has its own, as each has its own database)
 *   - the consent plugin is asking (enforce) and this visitor said yes to Statistics (the "analytics" group):
 *     while it only watches, nobody has been asked, so nobody is recorded
 *   - the visitor is not an admin: the owner's own clicks stay out of the numbers
 * Nothing here calls the service while a page is drawn: the key and the service's address are settings.
 *
 * In the page's own code, once the tag is there: Viewpoint.track('signup', {plan: 'family'}), and
 * data-vp-event / data-vp-view / data-vp-ignore attributes (the tracker's own docblock has them all).
 */
class Tracker {

    public const KEY_SETTING = 'viewpoint_site_key';

    public static function boot(): void {
        if (PHP_SAPI === 'cli') return;
        \Flight::before('start', function () {
            if (\Flight::has('sidecar.core_root')) return;   // a sidecar runs on core's code but is not this site
            \app\Chrome::add('prepare', dirname(__DIR__) . '/views/viewpoint/_nav.php');
            self::start();
        });
    }

    /** This site's key, '' when an admin has not set Viewpoint up here yet. */
    public static function key(): string {
        $k = trim((string) \Flight::getSetting(self::KEY_SETTING, 0));
        if ($k !== '' && !preg_match('/^vp_[a-f0-9]{24}$/', $k)) throw new \UnexpectedValueException("the setting " . self::KEY_SETTING . " is '{$k}', which is not a Viewpoint key: open /viewpoint to set it up again");
        return $k;
    }

    /** Is this site using Viewpoint? Then its service is on the consent list, and visitors are asked. */
    public static function active(array $ctx = []): bool { return self::key() !== ''; }

    public static function start(): void {
        try {
            $key = self::key();
            if (!self::shows($key, Settings::mode(), Choice::allows('analytics'), \Flight::hasLevel(LEVELS['ADMIN']))) return;
            $url = Client::knownUrl();
            if ($url === '') throw new \UnexpectedValueException('this site has a key but no service address (' . Client::URL_SETTING . '): open /viewpoint to set it up again');
            $tag = self::tag($url, $key);
            \Flight::response()->addResponseBodyCallback(fn($body) => Guard::inject((string) $body, $tag));
        } catch (\Throwable $e) {
            \Flight::get('log')->error('viewpoint: not added to this page: ' . $e->getMessage());
        }
    }

    /** Does this page get the tag? The whole rule, in one place: set up, asking, a yes, not an admin. */
    public static function shows(string $key, string $consentMode, bool $saidYes, bool $isAdmin): bool {
        return $key !== '' && $consentMode === 'enforce' && $saidYes && !$isAdmin;
    }

    public static function tag(string $url, string $key): string {
        if (!preg_match('#^https://[a-z0-9.-]+$#', $url)) throw new \InvalidArgumentException("'{$url}' is not a Viewpoint service address");
        if (!preg_match('/^vp_[a-f0-9]{24}$/', $key)) throw new \InvalidArgumentException("'{$key}' is not a Viewpoint key");
        return '<script src="' . $url . '/vp.js" data-site="' . $key . '" data-endpoint="' . $url . '" defer></script>';
    }
}
