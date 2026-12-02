<?php
/**
 * Siteanalytics — tiknix.com's own Google Analytics and Meta Pixel. Core's /connections is the hub for each PROJECT's
 * connections, so the platform's own site has no gallery to connect from: this page is that one card, for each of them
 * (?for=metapixel). Same connectors, same store, and the same plugins put the tags on pages, only for a visitor who said yes.
 */

namespace app;

use \Flight as Flight;
use app\BaseControls\Control;
use app\services\connectors\ConnectorRegistry;

class Siteanalytics extends Control {

    /** What each tool is here: its one field, the consent group it waits for, and how the page talks about it. */
    private const TOOLS = [
        'googleanalytics' => ['field' => 'measurement_id', 'group' => 'Statistics', 'off' => 'Stop counting visits to tiknix.com?',
                              'lead' => 'For tiknix.com itself. Each project connects its own under Connections.',
                              'running' => 'Visitors who said yes to Statistics are counted. Admins are not.'],
        'metapixel'       => ['field' => 'pixel_id', 'group' => 'Marketing', 'off' => 'Stop measuring Facebook and Instagram ads on tiknix.com?',
                              'lead' => 'Measures what Facebook and Instagram ads bring to tiknix.com. Each project connects its own under Connections.',
                              'running' => 'Visitors who said yes to Marketing are measured, and a build request counts as a Lead. Admins are not.'],
    ];

    private function tool(): ?string {
        $t = (string) $this->getParam('for', 'googleanalytics');
        if (!isset(self::TOOLS[$t])) { Flight::halt(404, 'No such tool'); return null; }
        return $t;
    }

    private function url(string $t): string { return '/siteanalytics' . ($t === 'googleanalytics' ? '' : '?for=' . $t); }

    public function index($params = []): void {
        if (($t = $this->tool()) === null) return;
        $spec = self::TOOLS[$t];
        $connector = ConnectorRegistry::get($t);
        $meta = $connector->meta();
        $field = $meta['fields'][0];
        $problems = [];
        $conn = ConnectionStore::for($t);
        $id = $conn ? (string) (json_decode((string) $conn->metadataJson, true)[$spec['field']] ?? '') : '';
        if (Flight::request()->method === 'POST') {
            if (!$this->validateCSRF()) return;
            $new = trim((string) $this->getParam($spec['field'], ''));
            try {
                $payload = $connector->validateApiKey('', [$spec['field'] => $new]);
                $payload['auth_type'] = 'api_key';
                if ($conn && (string) $conn->externalEid !== (string) $payload['external_eid']) $this->remove($t, (int) $conn->id);
                ConnectionStore::put($t, 'production', $payload);
                $this->flash('success', 'Saved.');
                Flight::redirect($this->url($t));
                return;
            } catch (\Exception $e) {
                $problems[$spec['field']] = $e->getMessage();
                $id = $new;
            }
        }
        $this->render('siteanalytics/index', ['title' => $meta['label'], 'tool' => $t, 'spec' => $spec, 'field' => $field,
            'accountUrl' => (string) ($meta['account_url'] ?? ''), 'id' => $id, 'connected' => (bool) $conn, 'problems' => $problems,
            'asking' => Concepts::has('consent') && \app\concepts\consent\Settings::mode() === 'enforce', 'plugin' => Concepts::has($t)]);
    }

    /** Stop: the connection goes. */
    public function off($params = []): void {
        if (!$this->validateCSRF()) return;
        if (($t = $this->tool()) === null) return;
        $conn = ConnectionStore::for($t);
        if ($conn) $this->remove($t, (int) $conn->id);
        $this->flash('success', ConnectorRegistry::get($t)->meta()['label'] . ' is off for this site.');
        Flight::redirect($this->url($t));
    }

    private function remove(string $t, int $id): void {
        $gone = ConnectionStore::withOwnDb(function () use ($id) { $c = Bean::load('connections', $id); if (!$c->id) return false; Bean::trash($c); return true; }, false);
        if (!$gone) throw new \RuntimeException("the {$t} connection #{$id} could not be removed");
    }
}
