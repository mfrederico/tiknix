<?php
/**
 * CorePin — every app container pins core's address twice: in /etc/hosts (git and composer reach core
 * without DNS) and as the PHP pool's trusted proxy (the one address whose X-Forwarded-Host the app
 * believes, app\Host). Both were written once, when the container was made. When core moved to a
 * new address they kept the old one: pd's and mileage's updates timed out, and an app stops believing
 * its proxy — every added domain is then served as its main site.
 *
 * So each container runs tenant/core-pin.php (/usr/local/sbin/tiknix-core-pin) at boot, before
 * PHP-FPM, taking core's address from public DNS; and core tells every container its address the
 * moment it changes (sweepIfMoved(), from the app watcher every ten minutes — over the private
 * network, so it works while the pins are wrong). DNS is the one thing to change if core moves again.
 *
 *   install($inst)   the script, its unit and the names it pins; then it runs once with core's address
 *   address()        core's address from public DNS (core's own /etc/hosts pins it too)
 *   sweep()          install() on every container
 *   sweepIfMoved()   sweep() only when address() is not the one recorded last time
 */

namespace app;

class CorePin {
    const SCRIPT = __DIR__ . '/../tenant/core-pin.php';
    const UNIT   = __DIR__ . '/../tenant/tiknix-core-pin.service';
    /** The address the last sweep pinned (data/, so it is the install's own). */
    const STATE  = 'data/core-address';

    /** Core's own name: its [app] baseurl host. */
    public static function host(): string {
        $h = strtolower((string) parse_url((string) \Flight::get('app.baseurl'), PHP_URL_HOST));
        if ($h === '') throw new \RuntimeException('CorePin: [app] baseurl in conf/config.ini names no host');
        return $h;
    }

    /** Core's address as the world sees it: public DNS, read directly (core's /etc/hosts pins its own name). */
    public static function address(): string {
        $r = @dns_get_record(self::host(), DNS_A);
        if (!is_array($r) || !$r) throw new \RuntimeException('CorePin: ' . self::host() . ' did not resolve in DNS');
        $ips = array_column($r, 'ip');
        sort($ips);
        return (string) $ips[0];
    }

    /**
     * Put the service in one container and run it with core's address. The names pinned: core's own, and any host the
     * container's git and composer use that public DNS says is core (an older container's tiknix2.tiknix.com).
     * @return string what the container said
     */
    public static function install(object $inst, ?string $ip = null): string {
        $ip ??= self::address();
        [$c, $o] = TenantHost::ssh($inst, 'root',
            "grep -hoE 'https://[^/\"[:space:]]+' /srv/app/composer.json /home/app/.git-credentials 2>/dev/null | sed -E 's#https://##; s#.*@##; s#:[0-9]+\$##' | sort -u",
            null, 30);
        if ($c !== 0) throw new \RuntimeException("CorePin: could not read {$inst->slug}'s git and composer hosts: " . trim((string) $o));
        $names = [self::host()];
        foreach (preg_split('/\s+/', trim((string) $o)) ?: [] as $n) {
            $n = strtolower($n);
            if ($n === '' || in_array($n, $names, true) || !Host::valid($n)) continue;
            $r = @dns_get_record($n, DNS_A);
            if (is_array($r) && in_array($ip, array_column($r, 'ip'), true)) $names[] = $n;
        }
        $script = 'set -e; install -d -m 755 /etc/tiknix'
            . '; printf %s ' . escapeshellarg(implode("\n", $names) . "\n") . ' > /etc/tiknix/core-host'
            . '; printf %s ' . escapeshellarg((string) file_get_contents(self::SCRIPT)) . ' > /usr/local/sbin/tiknix-core-pin'
            . '; chmod 755 /usr/local/sbin/tiknix-core-pin'
            . '; printf %s ' . escapeshellarg((string) file_get_contents(self::UNIT)) . ' > /etc/systemd/system/tiknix-core-pin.service'
            . '; systemctl daemon-reload; systemctl enable --quiet tiknix-core-pin.service'
            . '; /usr/local/sbin/tiknix-core-pin --ip=' . escapeshellarg($ip);
        [$c, $o] = TenantHost::ssh($inst, 'root', 'bash -s', $script, 60);
        if ($c !== 0) throw new \RuntimeException("CorePin: {$inst->slug}: " . trim((string) $o));
        return trim((string) $o);
    }

    /** install() on every app container; a line per container, ERROR lines for those that could not be reached. */
    public static function sweep(?string $ip = null): array {
        $ip ??= self::address();
        $said = [];
        foreach (Bean::find('instance', "ct_kind = 'tenant' AND ct_ip <> '' AND ct_vmid > 0 ORDER BY slug") as $inst) {
            try { $said[] = "{$inst->slug}: " . self::install($inst, $ip); }
            catch (\Throwable $e) { $said[] = "ERROR core-pin {$inst->slug}: " . $e->getMessage(); }
        }
        return $said;
    }

    /**
     * Sweep when core's address is not the one the last sweep pinned. Recorded only when every container took it, so one
     * that was down is tried again on the next run (and its own boot service catches it in any case).
     */
    public static function sweepIfMoved(): array {
        $ip = self::address();
        $file = Paths::root() . '/' . self::STATE;
        $was = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($was === $ip) return [];
        $said = self::sweep($ip);
        array_unshift($said, "core-pin: core's address is {$ip}" . ($was !== '' ? " (was {$was})" : '') . ': pinned in every app container');
        if (!array_filter($said, fn($l) => str_starts_with($l, 'ERROR')) && file_put_contents($file, $ip . "\n") === false) {
            $said[] = "ERROR core-pin: could not record the address in {$file}";
        }
        return $said;
    }
}
