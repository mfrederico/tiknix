<?php
/** tiknix.com's own Google Analytics and Meta Pixel page, in each state it can be in. */

namespace tests\unit;

use PHPUnit\Framework\TestCase;

class SiteanalyticsPageTest extends TestCase {

    /** The page as the controller hands it over, for one tool: the connector's own field and links. */
    private function page(string $tool, array $vars): string {
        $meta = \app\services\connectors\ConnectorRegistry::get($tool)->meta();
        $spec = (new \ReflectionClass(\app\Siteanalytics::class))->getConstant('TOOLS')[$tool];
        extract($vars + ['tool' => $tool, 'spec' => $spec, 'field' => $meta['fields'][0], 'accountUrl' => (string) $meta['account_url'], 'title' => $meta['label'],
                         'id' => '', 'connected' => false, 'problems' => [], 'asking' => false, 'plugin' => true]);
        ob_start();
        include \app\Paths::root() . '/views/siteanalytics/index.php';
        return (string) ob_get_clean();
    }

    public function testEachStateSaysWhatIsTrue(): void {
        $none = $this->page('googleanalytics', []);
        $this->assertStringNotContainsString('Not running yet', $none);
        $this->assertStringNotContainsString('Turn it off', $none, 'nothing to turn off');
        $this->assertStringContainsString('Not running yet', $this->page('googleanalytics', ['connected' => true, 'id' => 'G-ABCD1234']));
        $running = $this->page('googleanalytics', ['connected' => true, 'id' => 'G-ABCD1234', 'asking' => true]);
        $this->assertStringContainsString('Running.', $running);
        $this->assertStringContainsString('G-ABCD1234', $running);
        $this->assertStringContainsString('/siteanalytics/off', $running);
        $this->assertStringContainsString('plugin is off', $this->page('googleanalytics', ['plugin' => false, 'connected' => true]), 'never looks connected while doing nothing');
        $this->assertStringContainsString('not a Measurement ID', $this->page('googleanalytics', ['problems' => ['measurement_id' => 'That is not a Measurement ID.']]));
    }

    public function testTheMetaPixelHasItsOwnFieldAndWaitsForMarketing(): void {
        $p = $this->page('metapixel', ['connected' => true, 'id' => '123456789012345']);
        $this->assertStringContainsString('name="pixel_id"', $p);
        $this->assertStringContainsString('action="/siteanalytics?for=metapixel"', $p, 'saved as the Pixel, not as Google Analytics');
        $this->assertStringContainsString('/siteanalytics/off?for=metapixel', $p);
        $this->assertStringContainsString('yes to Marketing', $p);
        $this->assertStringNotContainsString('measurement_id', $p);
    }
}
