<?php
namespace app\concepts\viewpoint;

/**
 * Client — how this app talks to the Viewpoint service (viewpoint.tiknix.com). The app signs every call with its
 * own broker key (conf/broker.ini); the service knows the project from the key, never from the body. Where the
 * service is, core says once (/brokerinfo/viewpoint) and the answer is kept in the setting viewpoint_service_url.
 *
 * A call that fails — no answer, a refusal, {ok: false} — throws ServiceException with the service's own words
 * and status. Nothing here turns a failure into an empty answer. Tests set $transport. (Messaging's Client, the
 * same way on purpose: one way an app talks to a Tiknix service.)
 */
class ServiceException extends \RuntimeException {
    public function __construct(public int $status, public array $body, string $message) { parent::__construct($message); }
}

class Client {

    public const URL_SETTING = 'viewpoint_service_url';
    public const TIMEOUT = 20;

    /** @var null|callable(string $method, string $path, ?array $body): array{code:int,body:array} a fake service, for tests */
    public static $transport = null;

    /** The service's address: the setting, else core's answer (kept). */
    public static function url(): string {
        $u = self::knownUrl();
        if ($u !== '') return $u;
        [$core, $key] = self::broker();
        $r = self::http('GET', $core . '/brokerinfo/viewpoint', null, $key);
        $u = rtrim((string) ($r['body']['data']['url'] ?? ''), '/');
        if ($r['code'] !== 200 || $u === '') {
            throw new ServiceException($r['code'], $r['body'], "Tiknix did not say where Viewpoint is ({$r['code']}): "
                . (string) ($r['body']['error'] ?? $r['body']['message'] ?? json_encode($r['body'])) . " — is Viewpoint switched on for this project's owner?");
        }
        \Flight::setSetting(self::URL_SETTING, $u, 0);
        return $u;
    }

    /** The address as kept, without asking anyone: what a page's tag is built from. '' before the first call. */
    public static function knownUrl(): string {
        return rtrim(trim((string) \Flight::getSetting(self::URL_SETTING, 0)), '/');
    }

    /** @return array{0:string,1:string} core's address and this app's broker key, from conf/broker.ini */
    private static function broker(): array {
        $file = \app\Paths::root() . '/conf/broker.ini';
        $ini = is_file($file) ? (@parse_ini_file($file, true) ?: []) : [];
        $endpoint = (string) ($ini['broker']['endpoint'] ?? ''); $key = (string) ($ini['broker']['key'] ?? '');
        if ($endpoint === '' || $key === '') throw new \RuntimeException("{$file} has no [broker] endpoint and key: this app cannot reach Tiknix, so it cannot reach Viewpoint");
        $p = parse_url($endpoint);
        if (empty($p['host'])) throw new \RuntimeException("{$file}: the [broker] endpoint is not an address");
        return [($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), $key];
    }

    /** One call to /api/v1/{path}; the decoded answer (its ok is true). @throws ServiceException */
    public static function call(string $method, string $path, ?array $body = null): array {
        $path = ltrim($path, '/');
        if (self::$transport !== null) {
            $r = (self::$transport)($method, $path, $body);
        } else {
            [, $key] = self::broker();
            $r = self::http($method, self::url() . '/api/v1/' . $path, $body, $key);
        }
        if ($r['code'] >= 300 || empty($r['body']['ok'])) {
            throw new ServiceException($r['code'], $r['body'], "Viewpoint: {$method} /api/v1/{$path} answered {$r['code']}: " . (string) ($r['body']['error'] ?? $r['body']['raw'] ?? 'no answer'));
        }
        return $r['body'];
    }

    /** @return array{code:int, body:array} */
    private static function http(string $method, string $url, ?array $body, string $key): array {
        $ch = curl_init($url);
        $headers = ['Authorization: Bearer ' . $key, 'Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        // no curl_close(): deprecated in PHP 8.5, and a deprecation is turned into an exception here
        if ($raw === false) return ['code' => 0, 'body' => ['ok' => false, 'error' => 'no answer: ' . $err]];
        $doc = json_decode((string) $raw, true);
        return ['code' => $code, 'body' => is_array($doc) ? $doc : ['ok' => false, 'raw' => mb_substr((string) $raw, 0, 300)]];
    }

    /** The host this request is for: the site, for the service. */
    public static function host(): string {
        $host = strtolower((string) \app\Host::visitorHost());
        $host = (string) preg_replace('/:\d+$/', '', $host);
        if ($host === '') throw new \RuntimeException('Viewpoint: this request names no host, so it is not clear which site it is');
        return $host;
    }
}
