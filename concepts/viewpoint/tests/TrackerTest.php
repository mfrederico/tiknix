<?php
/** When a page gets the Viewpoint tag, and that what goes into the page can only be a key and a service address. */

namespace app\concepts\viewpoint\tests;

use app\concepts\viewpoint\Tracker;
use PHPUnit\Framework\TestCase;

class TrackerTest extends TestCase {

    private const KEY = 'vp_0123456789abcdef01234567';

    public function testOnlyAVisitorWhoSaidYesWhileTheSiteAsksIsRecorded(): void {
        $this->assertTrue(Tracker::shows(self::KEY, 'enforce', true, false), 'asking, a yes, a visitor: recorded');
        $this->assertFalse(Tracker::shows(self::KEY, 'watch', true, false), 'only watching: nobody was asked');
        $this->assertFalse(Tracker::shows(self::KEY, 'enforce', false, false), 'a no, or no answer yet');
        $this->assertFalse(Tracker::shows(self::KEY, 'enforce', true, true), 'an admin is never counted');
        $this->assertFalse(Tracker::shows('', 'enforce', true, false), 'not set up yet');
    }

    public function testTheTagCarriesTheKeyAndAddress(): void {
        $t = Tracker::tag('https://viewpoint.tiknix.com', self::KEY);
        $this->assertSame('<script src="https://viewpoint.tiknix.com/vp.js" data-site="' . self::KEY . '" data-endpoint="https://viewpoint.tiknix.com" defer></script>', $t);
    }

    public function testNothingElseGetsIntoThePage(): void {
        foreach ([['http://viewpoint.tiknix.com', self::KEY], ['https://x.com/"><script>', self::KEY], ['https://viewpoint.tiknix.com', 'vp_1"><script>'], ['https://viewpoint.tiknix.com', '']] as [$url, $key]) {
            try { Tracker::tag($url, $key); $this->fail("took {$url} {$key}"); }
            catch (\InvalidArgumentException $e) { $this->addToAssertionCount(1); }
        }
    }
}
