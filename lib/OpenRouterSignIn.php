<?php
/**
 * OpenRouterSignIn — "Sign in with OpenRouter" on /yourai: the member approves on openrouter.ai and comes back with a key for their
 * own OpenRouter account, instead of making one and pasting it. OpenRouter's OAuth with PKCE (openrouter.ai/docs, "OAuth PKCE"):
 *
 *   start()     a one-time verifier (kept in the member's session), its S256 challenge and a state, and the address to send them to
 *   exchange()  the code OpenRouter sends back, with the verifier, for the key (POST /api/v1/auth/keys)
 *
 * The key then goes where a pasted one does (MemberAi::save: tested, stored encrypted, Your AI when it answers). Their usage is
 * billed to their OpenRouter account. A code is single-use and lasts 10 minutes on OpenRouter's side.
 */

namespace app;

class OpenRouterSignIn {

    public const AUTH = 'https://openrouter.ai/auth';
    public const EXCHANGE = 'https://openrouter.ai/api/v1/auth/keys';
    /** How long a started sign-in may take before its return is refused (OpenRouter's codes last 10 minutes). */
    public const TTL = 900;

    /**
     * A new sign-in: what to keep in the session (verifier, state, when) and the address to send the member to.
     * @return array{url:string, keep:array{verifier:string, state:string, at:int}}
     */
    public static function start(string $callback): array {
        if (!preg_match('#^https://#', $callback)) throw new \InvalidArgumentException("OpenRouterSignIn: the return address must be https ({$callback})");
        $verifier = self::b64url(random_bytes(48));                     // 64 characters, inside RFC 7636's 43-128
        $state = self::b64url(random_bytes(24));
        $url = self::AUTH . '?' . http_build_query([
            'callback_url'          => $callback,
            'code_challenge'        => self::challenge($verifier),
            'code_challenge_method' => 'S256',
            'state'                 => $state,
            'key_label'             => 'Tiknix',
        ]);
        return ['url' => $url, 'keep' => ['verifier' => $verifier, 'state' => $state, 'at' => time()]];
    }

    /** RFC 7636 S256: base64url of the verifier's SHA-256, no padding. */
    public static function challenge(string $verifier): string {
        return self::b64url(hash('sha256', $verifier, true));
    }

    /**
     * Is this return the one this session started? Its state matches (hash_equals) and it is not older than TTL. The kept value is
     * used once: the caller removes it whatever the answer.
     */
    public static function returnMatches(?array $kept, string $state, ?int $now = null): bool {
        if (!$kept || ($kept['state'] ?? '') === '' || $state === '') return false;
        if (!hash_equals((string) $kept['state'], $state)) return false;
        return ($now ?? time()) - (int) ($kept['at'] ?? 0) <= self::TTL;
    }

    /**
     * The code for the member's key. $http(url, jsonBody): [status, body] — for tests; the default is curl.
     * @throws \RuntimeException with OpenRouter's own reason
     */
    public static function exchange(string $code, string $verifier, ?callable $http = null): string {
        if ($code === '' || $verifier === '') throw new \RuntimeException('OpenRouter sent no code back, so no key was made.');
        $body = json_encode(['code' => $code, 'code_verifier' => $verifier, 'code_challenge_method' => 'S256']);
        [$status, $answer] = ($http ?? [self::class, 'post'])(self::EXCHANGE, $body);
        $j = json_decode((string) $answer, true);
        if ($status !== 200 || !is_array($j) || !is_string($j['key'] ?? null) || $j['key'] === '') {
            $why = is_array($j) ? (string) ($j['error']['message'] ?? $j['message'] ?? '') : '';
            throw new \RuntimeException('OpenRouter did not give a key (HTTP ' . $status . ($why !== '' ? ': ' . $why : '') . ')'
                . ($status === 403 ? '. The sign-in took too long or was already used: start it again.' : '.'));
        }
        return $j['key'];
    }

    /** @return array{0:int, 1:string} */
    private static function post(string $url, string $json): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
                                CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $json]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        // NB: no curl_close() — deprecated and THROWS in the 8.5 web handler (bare 404).
        if ($body === false) throw new \RuntimeException("OpenRouter could not be reached ({$err}).");
        return [$status, (string) $body];
    }

    private static function b64url(string $raw): string {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
