<?php
/** Meta's Pixel: what a page gets once a visitor said yes to Marketing, and that nothing about a person can ride along. */

namespace app\concepts\metapixel\tests;


use app\concepts\metapixel\Pixel;
use PHPUnit\Framework\TestCase;

class PixelTest extends TestCase {

    public function testOnlyAPixelIdIsAccepted(): void {
        $this->assertTrue(Pixel::isId('123456789012345'));
        foreach (['', '12345', 'G-AB12CD34EF', "1234567890');alert(1)//", '123456789012345"><script>', '1234567890123456789012'] as $bad) $this->assertFalse(Pixel::isId($bad), $bad);
        $this->expectException(\InvalidArgumentException::class);
        Pixel::snippet("1234567890');alert(1)//");
    }

    public function testAnEventGoesOutOnlyAfterAYes(): void {
        $q = [['Lead', []]];
        $this->assertSame([$q, []], Pixel::settle($q, true, true, true, false), 'a yes: it goes');
        $this->assertSame([[], []], Pixel::settle($q, true, true, false, false), 'a no: it is gone');
        $this->assertSame([[], $q], Pixel::settle($q, true, false, false, false), 'no answer yet: it waits');
        $this->assertSame([[], $q], Pixel::settle($q, false, false, false, false), 'not asking yet: it waits');
        $this->assertSame([[], []], Pixel::settle($q, true, true, true, true), 'an admin is not counted');
    }

    public function testStandardEventsAreTrackedAndOthersAreCustom(): void {
        $s = Pixel::snippet('123456789012345', [['Lead', []], ['Purchase', ['value' => 49, 'currency' => 'USD']], ['build_form', []]]);
        $this->assertStringContainsString("fbq('track',\"Lead\",{});", $s);
        $this->assertStringContainsString("fbq('track',\"Purchase\",{\"value\":49,\"currency\":\"USD\"});", $s);
        $this->assertStringContainsString("fbq('trackCustom',\"build_form\",{});", $s);
        $this->assertLessThan(strpos($s, "fbq('init'"), strpos($s, "fbq('consent','grant')"));
        $this->assertLessThan(strpos($s, "fbq('track',\"Lead\""), strpos($s, "fbq('track','PageView')"));
    }

    public function testADetailCannotBreakOutOfThePage(): void {
        $s = Pixel::snippet('123456789012345', [['Lead', ['from' => "</script><b>'x"]]]);
        $this->assertStringNotContainsString('</script><b>', $s);
        $this->assertSame(1, substr_count($s, '</script>'));
        foreach (['1x', '', 'Lead Form', "Lead');x"] as $bad) {
            try { Pixel::event($bad); $this->fail("accepted {$bad}"); }
            catch (\InvalidArgumentException $e) { $this->assertStringContainsString('not an event name', $e->getMessage()); }
        }
        $this->expectException(\InvalidArgumentException::class);
        Pixel::event('Lead', ['who' => ['a@b.c']]);
    }

    public function testNothingLoadsWithoutScriptAndNoAdvancedMatching(): void {
        $s = Pixel::snippet('123456789012345');
        $this->assertStringNotContainsString('<noscript', $s, 'the no-script image would go to Meta without a yes');
        $this->assertStringNotContainsString('<img', $s);
        $this->assertMatchesRegularExpression("/fbq\\('init','123456789012345'\\);/", $s, 'init with the ID alone: no email, no phone');
    }
}
