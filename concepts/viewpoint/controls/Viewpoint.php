<?php
namespace app\concepts\viewpoint;

use \Flight as Flight;
use app\BaseControls\Control;

/**
 * Viewpoint — this site's page analytics, for admins (permission viewpoint::* = ADMIN, seeds/01).
 *   GET  /viewpoint            the numbers for a range (?range=24h|7d|30d|90d): visits, pages, entries and exits, events
 *   GET  /viewpoint/settings   what is recorded here;  POST saves it
 *
 * The first visit sets the site up: the service is asked for this host's site (made when there is none) and its key
 * is kept in the setting viewpoint_site_key, which is what puts the tag on visitors' pages (lib/Tracker.php). Every
 * number shown is the service's (lib/Client.php); when it does not answer, the page says so.
 */
class Viewpoint extends Control {

    // nav: Viewpoint in the admin menu (views/viewpoint/_nav.php, added by the plugin's boot)

    private const RANGES = ['24h' => 'Last 24 hours', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days'];
    private const KINDS = [
        'pageview' => ['Pages people open', 'Which pages, in what order, where visits begin and end.'],
        'scroll' => ['How far down they scroll', 'The deepest point on each page, and 25/50/75/100% marks.'],
        'click' => ['Where they click', 'The place on the page and what was clicked (links, buttons, your own data-vp-event names).'],
        'move' => ['How the pointer moves', 'The mouse path, sampled; the most data by far. For heat maps.'],
        'event' => ['Named events', 'Form sends (never what was typed), image views, and the site\'s own Viewpoint.track() events.'],
    ];

    public function index($params = []) {
        try {
            $host = $this->setUp();
            $range = (string) $this->getParam('range', '7d');
            if (!isset(self::RANGES[$range])) $range = '7d';
            $r = Client::call('GET', 'sites/' . rawurlencode($host) . '/summary?range=' . $range);
        } catch (ServiceException $e) { $this->unavailable($e); return; }
        $this->render('viewpoint/index', [
            'title' => 'Viewpoint', 'host' => $host, 'range' => $range, 'ranges' => self::RANGES, 'r' => $r,
            'asking' => \app\concepts\consent\Settings::mode() === 'enforce',
        ]);
    }

    /**
     * GET /viewpoint/heat[?path=&device=&range=&layer=] — the pages with something to draw, or one page's heat map: the page
     * itself in a frame (this site, so it always shows; admins are never recorded, so looking adds nothing), what visitors did
     * drawn over it by the service, the elements they click and how far down they read.
     */
    public function heat($params = []) {
        $range = (string) $this->getParam('range', '7d');
        if (!isset(self::RANGES[$range])) $range = '7d';
        $path = (string) $this->getParam('path', '');
        try {
            $host = $this->setUp();
            if ($path === '') {
                $pages = Client::call('GET', 'sites/' . rawurlencode($host) . '/heatpages?range=' . $range)['pages'];
                $this->render('viewpoint/heatpages', ['title' => 'Heat maps', 'host' => $host, 'range' => $range, 'ranges' => self::RANGES, 'pages' => $pages]);
                return;
            }
            $device = (string) $this->getParam('device', 'desktop');
            if (!in_array($device, ['desktop', 'tablet', 'mobile'], true)) $device = 'desktop';
            $h = Client::call('GET', 'sites/' . rawurlencode($host) . '/heat?' . http_build_query(['path' => $path, 'range' => $range, 'device' => $device]))['heat'];
        } catch (ServiceException $e) {
            if ($e->status === 422 && $path !== '') { Flight::redirect('/viewpoint/heat'); return; }
            $this->unavailable($e, '/viewpoint');
            return;
        }
        $layer = (string) $this->getParam('layer', 'clicks') === 'moves' ? 'moves' : 'clicks';
        $this->render('viewpoint/heat', ['title' => 'Heat map: ' . $path, 'host' => $host, 'range' => $range, 'ranges' => self::RANGES, 'h' => $h, 'layer' => $layer,
            'link' => fn(array $q) => '/viewpoint/heat?' . http_build_query(array_merge(['path' => $path, 'device' => $device, 'range' => $range, 'layer' => $layer], $q))]);
    }

    public function settings($params = []) {
        try {
            $host = $this->setUp();
            $site = Client::call('GET', 'sites/' . rawurlencode($host))['site'];
        } catch (ServiceException $e) { $this->unavailable($e, '/viewpoint'); return; }

        $problems = [];
        $values = self::formValues($site['settings']);
        if (Flight::request()->method === 'POST') {
            if (!$this->validateCSRF()) return;
            $in = $this->getParams();
            $values = $in;
            try {
                $out = self::fromForm($in);
                Client::call('PATCH', 'sites/' . rawurlencode($host) . '/settings', $out);
                $this->flash('success', 'Saved. Visitors\' pages pick it up within five minutes.');
                Flight::redirect('/viewpoint');
                return;
            } catch (\InvalidArgumentException $e) {
                $problems[$e->getCode() === 1 ? 'exclude' : 'move_ms'] = $e->getMessage();
            } catch (ServiceException $e) {
                if ($e->status !== 422) { $this->unavailable($e, '/viewpoint'); return; }
                $problems['_'] = (string) ($e->body['error'] ?? $e->getMessage());
            }
        }
        $this->render('viewpoint/settings', ['title' => 'What Viewpoint records', 'host' => $host, 'kinds' => self::KINDS,
            'values' => $values, 'problems' => $problems, 'snippet' => (string) $site['snippet']]);
    }

    /** This host's site at the service, made on first use; its key kept for the tag. @return string the host */
    private function setUp(): string {
        $host = Client::host();
        if (Tracker::key() === '') {
            $site = Client::call('PUT', 'sites/' . rawurlencode($host), ['name' => (string) Flight::siteName()])['site'];
            Flight::setSetting(Tracker::KEY_SETTING, (string) $site['key'], 0);
            Flight::get('log')->info('viewpoint: this site is set up', ['host' => $host]);
        }
        return $host;
    }

    private static function formValues(array $s): array {
        $v = [];
        foreach (array_keys(self::KINDS) as $k) $v['kind_' . $k] = !empty($s['kinds'][$k]);
        $v['move_ms'] = (string) $s['move_ms'];
        $v['retention_days'] = (string) $s['retention_days'];
        $v['exclude'] = implode("\n", (array) $s['exclude']);
        return $v;
    }

    /** The form, as the service's settings. A number that is not one, or a line that is not a path, is refused here. */
    private static function fromForm(array $in): array {
        $kinds = [];
        foreach (array_keys(self::KINDS) as $k) $kinds[$k] = !empty($in['kind_' . $k]);
        foreach (['move_ms', 'retention_days'] as $n) {
            if (!ctype_digit(trim((string) ($in[$n] ?? '')))) throw new \InvalidArgumentException(($n === 'move_ms' ? 'The sample rate' : 'How long to keep') . ' is a whole number.');
        }
        $exclude = [];
        foreach (preg_split('/\R/', (string) ($in['exclude'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if ($line[0] !== '/') throw new \InvalidArgumentException("\"{$line}\" is not a path: each line starts with /, like /admin", 1);
            $exclude[] = $line;
        }
        return ['kinds' => $kinds, 'move_ms' => (int) $in['move_ms'], 'retention_days' => (int) $in['retention_days'], 'exclude' => $exclude];
    }

    private function unavailable(ServiceException $e, string $back = '/'): void {
        Flight::get('log')->error('viewpoint: ' . $e->getMessage());
        $this->render('viewpoint/unavailable', ['title' => 'Viewpoint is not answering', 'why' => $e->getMessage(), 'back' => $back]);
    }
}
