<?php
/**
 * Pixel — Meta's Pixel on a page, only for a visitor who said yes to Marketing while the site is asking. Before a yes nothing
 * loads from Meta and nothing is sent: no script, no "noscript" image (that one would go out without asking, so it is never
 * drawn). No advanced matching: an email or a phone number never goes to Meta from here. Admins are not counted, so the
 * owner's own clicks stay out of the ad results. The ID is a connection (Connections, Marketing, Meta Pixel), so each site of
 * an app has its own.
 */

namespace app\concepts\metapixel;

use app\concepts\consent\{Choice, Guard, Settings};

class Pixel {

    private const QUEUE = 'metapixel_events';
    private const MAX_QUEUED = 10;
    private const ID_RE = '/^[0-9]{10,20}$/';
    /** Meta's standard events (fbq 'track'); any other name is a custom event ('trackCustom'). */
    public const STANDARD = ['AddPaymentInfo', 'AddToCart', 'AddToWishlist', 'CompleteRegistration', 'Contact', 'CustomizeProduct', 'Donate',
        'FindLocation', 'InitiateCheckout', 'Lead', 'Purchase', 'Schedule', 'Search', 'StartTrial', 'SubmitApplication', 'Subscribe', 'ViewContent'];

    public static function boot(): void {
        if (PHP_SAPI === 'cli') return;
        \Flight::before('start', function () {
            if (\Flight::has('sidecar.core_root')) return;   // a sidecar runs on core's code but is not this site
            // the connection's second step is done when the site is asking
            \app\ConnectorSetup::extend('metapixel', function (array $steps) {
                foreach ($steps as $i => $s) if ($s['id'] === 'asking') $steps[$i]['met'] = Settings::mode() === 'enforce';
                return $steps;
            });
            self::start();
        });
    }

    public static function isId(string $id): bool { return (bool) preg_match(self::ID_RE, $id); }

    /** The connected Pixel ID, '' when this site has none. A connection without a readable ID is a fault. */
    public static function id(): string {
        $conn = \app\ConnectionStore::for('metapixel');
        if (!$conn) return '';
        $meta = json_decode((string) $conn->metadataJson, true);
        $id = is_array($meta) ? (string) ($meta['pixel_id'] ?? '') : '';
        if (!self::isId($id)) throw new \UnexpectedValueException("the Meta Pixel connection #{$conn->id} holds no Pixel ID: connect it again under Connections");
        return $id;
    }

    /** Is this site using the Pixel? Then Meta's hosts are on the consent list, and visitors are asked. */
    public static function active(array $ctx = []): bool { return self::id() !== ''; }

    public static function start(): void {
        try {
            $id = self::id();
            if ($id === '') return;
            self::watchSignups();
            $mode = Settings::mode();
            $admin = \Flight::hasLevel(LEVELS['ADMIN']);
            $answered = Choice::current() !== null;
            $yes = Choice::allows('marketing');
            [$send, $keep] = self::settle((array) ($_SESSION[self::QUEUE] ?? []), $mode === 'enforce', $answered, $yes, $admin);
            if (isset($_SESSION[self::QUEUE])) $_SESSION[self::QUEUE] = $keep;
            if ($mode !== 'enforce' || !$yes || $admin) return;
            $snippet = self::snippet($id, $send);
            \Flight::response()->addResponseBodyCallback(fn($body) => Guard::inject((string) $body, $snippet));
        } catch (\Throwable $e) {
            \Flight::get('log')->error('metapixel: not added to this page: ' . $e->getMessage());
        }
    }

    /**
     * Something happened that the owner's ads should count: it waits in this visitor's session and goes out on their next page,
     * in their browser, only if they said yes to Marketing. A standard name (Lead, CompleteRegistration, Purchase …) is one Meta
     * optimises ads for; any other is a custom event. Meta stores the details, so never put a name, an email or anything else
     * about a person in them.
     *   Pixel::event('Lead');   Pixel::event('Purchase', ['value' => 49, 'currency' => 'USD']);
     */
    public static function event(string $name, array $params = []): void {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $name)) throw new \InvalidArgumentException("'{$name}' is not an event name: letters, digits and _, starting with a letter");
        foreach ($params as $k => $v) if (!is_string($k) || !is_scalar($v)) throw new \InvalidArgumentException("event {$name}: a detail is a name and a plain value");
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $q = (array) ($_SESSION[self::QUEUE] ?? []);
        $q[] = [$name, $params];
        $_SESSION[self::QUEUE] = array_slice($q, -self::MAX_QUEUED);
    }

    /**
     * What goes out now and what waits. No answer yet: it waits, the banner is on the page. A no, or an admin: it is dropped.
     * @return array{0:array,1:array} [send, keep]
     */
    public static function settle(array $queue, bool $asking, bool $answered, bool $yes, bool $admin): array {
        if ($admin || ($answered && !$yes)) return [[], []];
        if (!$asking || !$answered) return [[], $queue];
        return [$queue, []];
    }

    /** A new account, whichever way it was made. The app's own hook still runs first. */
    private static function watchSignups(): void {
        $wrap = fn(?callable $prev) => function (int $memberId) use ($prev): void {
            if ($prev !== null) $prev($memberId);
            self::event('CompleteRegistration');
        };
        \app\Auth::$onNewMember = $wrap(\app\Auth::$onNewMember);
        $google = 'app\\plugins\\GoogleAuth';   // only where Google sign-in is installed
        if (class_exists($google)) $google::$onNewMember = $wrap($google::$onNewMember);
    }

    /** Meta's loader, consent granted (this is only drawn after a yes), the Pixel, the page view, then what waited. */
    public static function snippet(string $id, array $events = []): string {
        if (!self::isId($id)) throw new \InvalidArgumentException("'{$id}' is not a Pixel ID");
        $calls = '';
        foreach ($events as [$name, $params]) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', (string) $name)) continue;
            $how = in_array($name, self::STANDARD, true) ? 'track' : 'trackCustom';
            $calls .= "fbq('{$how}'," . json_encode((string) $name) . ',' . json_encode((object) $params, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');';
        }
        return "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};"
             . "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;"
             . "s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
             . "fbq('consent','grant');fbq('init','{$id}');fbq('track','PageView');{$calls}</script>";
    }
}
