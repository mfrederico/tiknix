<?php
/**
 * The runtime's sign-in, held to what an identity provider needs (auth.tiknix's review, 2026-12-02): a sign-in sends nobody
 * to another site, every way in starts a new session id, and a Google sign-in is finished only in the browser that started it.
 */

namespace tests\unit;

use app\Auth;
use PHPUnit\Framework\TestCase;

class SignInSafetyTest extends TestCase {

    private $hadLog;

    protected function setUp(): void {
        // the refusals are logged; a test run has no app log
        $this->hadLog = \Flight::get('log');
        if ($this->hadLog === null) \Flight::set('log', new \Psr\Log\NullLogger());
    }

    protected function tearDown(): void { \Flight::set('log', $this->hadLog); }

    public function testASignInOnlySendsPeopleToThisSitesOwnPages(): void {
        foreach (['/dashboard', '/cafe/customers?id=4', '/a/b#c', '/'] as $ok) $this->assertSame($ok, Auth::localPath($ok), $ok);
        foreach (['https://evil.example/', '//evil.example', '/\\evil.example', "/\tevil", "/a\nb", 'evil.example', 'javascript:alert(1)', '', ' /x', '/a\\b']
                 as $bad) {
            $this->assertSame('/dashboard', Auth::localPath($bad), json_encode($bad));
        }
    }

    public function testEveryWayInStartsANewSessionId(): void {
        $src = (string) file_get_contents(\app\Paths::runtime() . '/controls/Auth.php');
        preg_match_all('/\$_SESSION\[\'member\'\]\s*=/', $src, $sets, PREG_OFFSET_CAPTURE);
        $this->assertCount(1, $sets[0], 'one place in Auth signs a member in: startSession()');
        $start = strpos($src, 'private function startSession(');
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $sets[0][0][1]);
        $this->assertLessThan(strpos($src, '$_SESSION[\'member\']', $start), strpos($src, 'session_regenerate_id(true)', $start), 'a new id before the member goes in');
        $this->assertStringNotContainsString("->redirect ?? '/dashboard';", $src, 'the login form\'s target is checked where it is read');
    }

    public function testAGoogleSignInIsFinishedOnlyInTheBrowserThatStartedIt(): void {
        $had = $_SESSION ?? null;
        try {
            $_SESSION = [];
            $r = \app\plugins\GoogleAuth::handleCallback('a-code', 'any-state');
            $this->assertFalse($r['success'], 'no state was ever given to this browser');
            $this->assertStringContainsString('not started from this browser', $r['error']);

            $_SESSION = ['google_oauth_state' => 'expected'];
            $this->assertFalse(\app\plugins\GoogleAuth::handleCallback('a-code', null)['success'], 'a callback without its state');
            $_SESSION = ['google_oauth_state' => 'expected'];
            $this->assertFalse(\app\plugins\GoogleAuth::handleCallback('a-code', 'other')['success'], 'someone else\'s state');
            $this->assertArrayNotHasKey('google_oauth_state', $_SESSION, 'a state is used once');
        } finally {
            if ($had === null) unset($_SESSION); else $_SESSION = $had;
        }
    }

    /** The bot check goes into whichever login page is drawn (an app may have its own copy), inside the password form. */
    public function testTheBotCheckGoesIntoThePasswordFormAboveItsButton(): void {
        $page = '<form action="/auth/passkeylogin"><button type="submit">Passkey</button></form>'
              . '<form method="POST" action="/auth/dologin"><input name="username"><button type="submit" class="btn">Login</button></form>';
        $out = Auth::intoLoginForm($page, '<div id="ts"></div>');
        $this->assertNotNull($out);
        $form = strpos($out, '/auth/dologin');
        $this->assertGreaterThan($form, strpos($out, '<div id="ts">'), 'in the password form, not the passkey one');
        $this->assertLessThan(strpos($out, 'Login</button>'), strpos($out, '<div id="ts">'), 'above the button');
        $this->assertSame("<form action='/auth/dologin'><input>X</form>", Auth::intoLoginForm("<form action='/auth/dologin'><input></form>", 'X'), 'no button: at the end of the form');
        $this->assertNull(Auth::intoLoginForm('<form action="/elsewhere"></form>', 'X'), 'no password form: said, not guessed');
        $this->assertNull(Auth::intoLoginForm('<form action="/auth/dologin"><input>', 'X'), 'a form never closed');
    }

    /** Only an after-build check account skips it, and only while that account exists. */
    public function testOnlyALiveCheckAccountSkipsTheBotCheck(): void {
        $src = (string) file_get_contents(\app\Paths::runtime() . '/controls/Auth.php');
        $fn = substr($src, strpos($src, 'public static function loginChallengePassed('), 700);
        $this->assertStringContainsString('QaAccounts::isTestAccount($login)', $fn);
        $this->assertStringContainsString('Model_Member::byEmail($login, true)', $fn, 'an active account by that address, not the pattern alone');
        $this->assertLessThan(strpos($src, 'Model_Member::byLogin((string) $login)'), strpos($src, 'self::loginChallengePassed('), 'checked before any password is tried');
    }

    public function testGoogleNeedsAVerifiedAddressAndAnOpenDoorForNewAccounts(): void {
        $src = (string) file_get_contents(\app\Paths::runtime() . '/lib/plugins/GoogleAuth.php');
        $this->assertMatchesRegularExpression("/\\['verified_email'\\] \\?\\? false\\) !== true/", $src);
        $create = strpos($src, "Bean::dispense('member')");
        $this->assertLessThan($create, strpos($src, 'Auth::registrationOpen()'), 'closed registration closes Google\'s way in too');
    }
}
