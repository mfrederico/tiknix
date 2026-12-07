<?php
/** "Sign in with OpenRouter" on /yourai: the PKCE pieces, the return check and the code-for-key exchange (no network: $http stands in). */

namespace tests\unit;

use app\OpenRouterSignIn;
use PHPUnit\Framework\TestCase;

class OpenRouterSignInTest extends TestCase {

    public function testTheChallengeIsRfc7636s(): void {
        // RFC 7636, appendix B
        $this->assertSame('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', OpenRouterSignIn::challenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'));
    }

    public function testASignInSendsTheChallengeNeverTheVerifier(): void {
        $s = OpenRouterSignIn::start('https://tiknix.com/yourai/openroutercallback');
        parse_str((string) parse_url($s['url'], PHP_URL_QUERY), $q);
        $this->assertStringStartsWith(OpenRouterSignIn::AUTH . '?', $s['url']);
        $this->assertSame('https://tiknix.com/yourai/openroutercallback', $q['callback_url']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(OpenRouterSignIn::challenge($s['keep']['verifier']), $q['code_challenge']);
        $this->assertSame($s['keep']['state'], $q['state']);
        $this->assertStringNotContainsString($s['keep']['verifier'], $s['url'], 'the verifier stays in the session');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43,128}$/', $s['keep']['verifier']);
        $this->assertNotSame($s['keep']['state'], OpenRouterSignIn::start('https://tiknix.com/x')['keep']['state'], 'a new state each time');
        $this->expectException(\InvalidArgumentException::class);
        OpenRouterSignIn::start('http://tiknix.com/yourai/openroutercallback');
    }

    public function testOnlyTheReturnThisSessionStartedIsTaken(): void {
        $kept = ['verifier' => 'v', 'state' => 'abc', 'at' => 1000];
        $this->assertTrue(OpenRouterSignIn::returnMatches($kept, 'abc', 1000 + 60));
        $this->assertFalse(OpenRouterSignIn::returnMatches($kept, 'abd', 1060), 'another state');
        $this->assertFalse(OpenRouterSignIn::returnMatches($kept, '', 1060), 'no state');
        $this->assertFalse(OpenRouterSignIn::returnMatches(null, 'abc', 1060), 'nothing started in this session');
        $this->assertFalse(OpenRouterSignIn::returnMatches($kept, 'abc', 1000 + OpenRouterSignIn::TTL + 1), 'too late');
    }

    public function testTheCodeBecomesAKeyOrSaysWhyNot(): void {
        $sent = null;
        $key = OpenRouterSignIn::exchange('the-code', 'the-verifier', function (string $url, string $body) use (&$sent) {
            $sent = [$url, json_decode($body, true)];
            return [200, '{"key":"sk-or-v1-abc","user_id":"u1"}'];
        });
        $this->assertSame('sk-or-v1-abc', $key);
        $this->assertSame(OpenRouterSignIn::EXCHANGE, $sent[0]);
        $this->assertSame(['code' => 'the-code', 'code_verifier' => 'the-verifier', 'code_challenge_method' => 'S256'], $sent[1]);

        try {
            OpenRouterSignIn::exchange('used', 'v', fn() => [403, '{"error":{"message":"Invalid code"}}']);
            $this->fail('a refused code made a key');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('HTTP 403: Invalid code', $e->getMessage());
            $this->assertStringContainsString('start it again', $e->getMessage());
        }
        $this->expectException(\RuntimeException::class);
        OpenRouterSignIn::exchange('c', 'v', fn() => [200, '{"key":""}']);   // a 200 without a key is not a key
    }
}
