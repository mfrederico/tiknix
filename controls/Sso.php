<?php
/**
 * Sso — what auth.tiknix.com asks of this site (lib/TiknixAuth.php).
 *
 * Someone our firewall has blocked cannot load this site, so they cannot log in here. auth.tiknix.com is
 * outside the firewall: they type their login for THIS site there (https://auth.tiknix.com/unblock), and:
 *
 *   POST /sso/check   its server asks ours: is this email and password right?  -> JSON
 *   POST /sso/enter   after it has unblocked their address, their browser arrives with a token that says
 *                     "your own check said yes for member N": they are signed in, as a password would
 *
 * Both requests are proven by a token auth.tiknix.com signs (checked against its public keys), each usable
 * once and for a minute. Neither takes a session or a CSRF token: the first is not a browser, the second
 * is a browser arriving from another site with nothing but the token.
 */

namespace app;

use \Flight as Flight;
use app\BaseControls\Control;
use Tiknix\Auth\AuthException;

// nav: none — called by auth.tiknix.com's server, and by a browser it sends here
class Sso extends Control {

    /** POST /sso/check */
    public function check($params = []): void {
        if (!$this->ours('POST')) return;
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        try {
            $req = TiknixAuth::client()->providerRequest(stripos($header, 'Bearer ') === 0 ? substr($header, 7) : '', 'credential_check');
        } catch (AuthException $e) {
            $this->logger->warning('sso/check refused: ' . $e->getMessage(), ['from' => (string) Flight::request()->ip]);
            Flight::json(['error' => 'invalid_token'], 401);
            return;
        }
        if (!TiknixAuth::firstUse($req['jti'], $req['exp'])) {
            $this->logger->warning('sso/check refused: this request was already used', ['jti' => $req['jti']]);
            Flight::json(['error' => 'replayed'], 401);
            return;
        }
        $d = Flight::request()->data;
        $login = trim((string) ($d->email ?? ''));
        $password = (string) ($d->password ?? '');
        $ip = (string) ($d->ip ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) { Flight::json(['error' => 'invalid_request', 'error_description' => 'ip is not an address.'], 400); return; }

        // The same budget as the login form (5 tries in 5 minutes for an address), plus one per account. Counted
        // on the server: the caller is auth's server, with no session, and its own address says nothing.
        if (!RateLimiter::shared('ssocheck:ip:' . $ip, 5, 300) || !RateLimiter::shared('ssocheck:who:' . hash('sha256', strtolower($login)), 5, 300)) {
            $this->logger->warning('sso/check throttled', ['ip' => $ip]);
            $this->answer('throttled');
            return;
        }
        $member = ($login === '' || $password === '' || strlen($password) > 1024) ? null : \Model_Member::byLogin($login);
        // As the login form refuses: no account, no password of its own (Google), the seeded default, a wrong one.
        $right = $member && (string) $member->password !== '' && !$member->passwordIsSeeded() && password_verify($password, (string) $member->password);
        if (!$right) {
            $this->logger->warning('sso/check: not right', ['ip' => $ip, 'member' => $member ? (int) $member->id : null]);
            $this->answer('no');
            return;
        }
        $this->logger->info('sso/check: right', ['ip' => $ip, 'member' => (int) $member->id]);
        $this->answer('ok', ['subject' => (string) $member->id, 'continue' => rtrim((string) Flight::get('app.baseurl'), '/') . '/sso/enter']);
    }

    /** POST /sso/enter */
    public function enter($params = []): void {
        if (!$this->ours('POST')) return;
        try {
            $req = TiknixAuth::client()->providerRequest((string) (Flight::request()->data->token ?? ''), 'signin');
        } catch (AuthException $e) {
            $this->refuse('the token did not check out: ' . $e->getMessage());
            return;
        }
        if (!hash_equals($req['ip'], (string) Flight::request()->ip)) { $this->refuse("the token is for {$req['ip']}, the request is from " . Flight::request()->ip); return; }
        if (!TiknixAuth::firstUse($req['jti'], $req['exp'])) { $this->refuse('the token was already used'); return; }
        $member = ctype_digit($req['subject']) ? Bean::load('member', (int) $req['subject']) : null;
        if (!$member || !$member->id || (string) $member->status !== 'active') { $this->refuse("member '{$req['subject']}' is not an active account"); return; }

        // As a correct password would: a new session, and an admin's second step first.
        $next = SignInLink::startSession($member, '');
        $done = isset($_SESSION['member']);
        $this->logger->info($done ? 'Signed in after an unblock at auth.tiknix.com' : 'Password step taken from auth.tiknix.com; second step next', ['id' => (int) $member->id]);
        if ($done) Flight::response()->header('X-Auth-Result', 'ok');      // the firewall reads it from the log; nginx hides it
        Flight::redirect($next);
    }

    private function answer(string $status, array $more = []): void {
        // Reported to the firewall as a sign-in attempt, so guessing through here is counted like guessing at the form.
        Flight::response()->header('X-Auth-Result', ['ok' => 'ok', 'no' => 'fail', 'throttled' => 'throttled'][$status])->header('Cache-Control', 'no-store');
        Flight::json(['status' => $status] + $more);
    }

    /** A token that cannot be used: by now their address is clear, so the ordinary login page works for them. */
    private function refuse(string $why): void {
        $this->logger->warning('sso/enter refused: ' . $why, ['from' => (string) Flight::request()->ip]);
        $this->flash('error', 'That sign-in link was already used or has run out. Please log in.');
        Flight::redirect('/auth/login');
    }

    /** These routes exist only where the connection is configured, and only for the method they take. */
    private function ours(string $method): bool {
        if (!TiknixAuth::isConfigured()) { Flight::notFound(); return false; }
        if (Flight::request()->method !== $method) { Flight::json(['error' => 'method_not_allowed'], 405); return false; }
        return true;
    }
}
