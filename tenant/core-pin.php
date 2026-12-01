#!/usr/bin/env php
<?php
/**
 * tiknix-core-pin — keep this container's two pins of core's address current. Installed by core
 * (app\CorePin) as /usr/local/sbin/tiknix-core-pin, with /etc/tiknix/core-host naming core: one name a
 * line, the first core's own (its [app] baseurl host), then any other name of core this container
 * uses (an older container fetches its updates from tiknix2.tiknix.com).
 *
 *   /etc/hosts                       "<ip> <host>": git and composer reach core without DNS or the
 *                                    upstream gateway (and so does repairing a tenant from core)
 *   the FPM pool's                   the one address whose X-Forwarded-Host the app believes (app\Host):
 *   env[TIKNIX_TRUSTED_PROXY]        stale, every added domain of the app is served as its main site
 *
 * Both were written once, when the container was made, so when core moved to a new address they
 * kept the old one: updates timed out, and the proxy was no longer believed.
 *
 *   tiknix-core-pin             at boot (tiknix-core-pin.service, before PHP-FPM): core's address
 *                               from public DNS, read directly (not through /etc/hosts, which holds
 *                               the pin being checked)
 *   tiknix-core-pin --ip=X      core says its address (app\CorePin, over the private network)
 *
 * When DNS does not answer, nothing is changed and it exits 1 (the unit shows failed, the journal
 * says why): the pins are left as they were, never replaced by a guess.
 */

$names = array_values(array_filter(array_map('trim', file('/etc/tiknix/core-host') ?: [])));
foreach ($names as $n) if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $n)) { fwrite(STDERR, "ERROR tiknix-core-pin: /etc/tiknix/core-host has '{$n}', not a host name\n"); exit(2); }
if (!$names) { fwrite(STDERR, "ERROR tiknix-core-pin: /etc/tiknix/core-host names no host\n"); exit(2); }
$host = $names[0];

$ip = '';
foreach (array_slice($argv, 1) as $a) if (str_starts_with($a, '--ip=')) $ip = substr($a, 5);
if ($ip !== '') {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) { fwrite(STDERR, "ERROR tiknix-core-pin: '{$ip}' is not an IPv4 address\n"); exit(2); }
    $from = 'core';
} else {
    // at boot the network may still be coming up: a few tries before saying DNS did not answer
    for ($i = 0; $i < 10 && $ip === ''; $i++) {
        $r = @dns_get_record($host, DNS_A);
        if (is_array($r) && $r) { $ips = array_column($r, 'ip'); sort($ips); $ip = (string) $ips[0]; }
        else sleep(3);
    }
    if ($ip === '') { fwrite(STDERR, "ERROR tiknix-core-pin: {$host} did not resolve in DNS; the pins are left as they were\n"); exit(1); }
    $from = 'DNS';
}

$said = [];

// 1) /etc/hosts: every line naming one of core's names goes, and one current line per name is written
$lines = preg_split('/\R/', rtrim((string) file_get_contents('/etc/hosts'), "\n"));
$isCore = fn($l) => (bool) array_filter($names, fn($n) => preg_match('/^\s*[0-9a-f.:]+\s+(\S+\s+)*' . preg_quote($n, '/') . '(\s|$)/i', $l));
$mine = array_values(array_filter($lines, $isCore));
$want = array_map(fn($n) => "{$ip} {$n}", $names);
if ($mine !== $want) {
    $keep = array_merge(array_values(array_filter($lines, fn($l) => !$isCore($l))), $want);
    // /etc/hosts may be a bind mount (LXC): written in place, not renamed over
    if (file_put_contents('/etc/hosts', implode("\n", $keep) . "\n") === false) { fwrite(STDERR, "ERROR tiknix-core-pin: could not write /etc/hosts\n"); exit(3); }
    $said[] = '/etc/hosts: ' . ($mine ? implode(' | ', $mine) : 'none') . ' → ' . implode(' | ', $want);
}

// 2) the FPM pool's trusted proxy
$reload = '';
foreach (glob('/etc/php/*/fpm/pool.d/app.conf') ?: [] as $pool) {
    $conf = (string) file_get_contents($pool);
    $want = "env[TIKNIX_TRUSTED_PROXY] = {$ip}";
    preg_match_all('/^env\[TIKNIX_TRUSTED_PROXY\][ \t]*=[ \t]*(\S*)[ \t]*$/m', $conf, $m);
    if ($m[1] === [$ip]) continue;   // exactly one line, with core's address
    $m = [1 => implode(',', $m[1]) ?: null];
    $conf = preg_replace('/^env\[TIKNIX_TRUSTED_PROXY\].*\R?/m', '', $conf);
    if (file_put_contents($pool, rtrim($conf, "\n") . "\n{$want}\n") === false) { fwrite(STDERR, "ERROR tiknix-core-pin: could not write {$pool}\n"); exit(3); }
    $said[] = "{$pool}: trusted proxy " . ($m[1] ?? 'none') . " → {$ip}";
    if (preg_match('#^/etc/php/([0-9.]+)/#', $pool, $v)) $reload = "php{$v[1]}-fpm";
}
if ($reload !== '') {
    // At boot this runs before FPM starts, which then reads the new pool. Later, FPM is reloaded — queued, not waited
    // for: the unit is ordered before FPM, so a reload waited for from inside it waits on the unit itself (a deadlock
    // until the start timeout).
    exec('systemctl is-active --quiet ' . escapeshellarg($reload), $o, $active);
    if ($active === 0) {
        exec('systemctl reload --no-block ' . escapeshellarg($reload) . ' 2>&1', $o, $rc);
        $said[] = $rc === 0 ? "{$reload} reload queued" : "ERROR {$reload} reload was refused: " . implode(' ', $o);
        if ($rc !== 0) { fwrite(STDERR, end($said) . "\n"); exit(4); }
    }
}

echo $said ? "core {$host} is {$ip} ({$from}): " . implode('; ', $said) . "\n" : "core {$host} is {$ip} ({$from}): pins current\n";
