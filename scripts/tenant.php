<?php
/**
 * tenant.php — make an app and give it its own container (RUNTIME-SPLIT-MAP.md step 4).
 *
 *   php scripts/tenant.php --new-app=SLUG --name="Display Name" [--member=1]
 *   php scripts/tenant.php --build-template               the tenant image: base.sh + seal.sh → a template
 *   php scripts/tenant.php --create=SLUG                  a linked clone of the newest template
 *   php scripts/tenant.php --provision=SLUG --domain=HOST the app on it (tenant/app.sh)
 *   php scripts/tenant.php --publish=SLUG --domain=HOST   serve HOST from the container
 *   php scripts/tenant.php --up=SLUG --domain=HOST        create + provision + publish
 *   php scripts/tenant.php --ssh=SLUG [--root] -- CMD…    run a command in the tenant (as app)
 *   php scripts/tenant.php --clitool=SLUG -- ARGS…        the app's own clitool, in /srv/app (as app)
 *   php scripts/tenant.php --your-ai=SLUG                 the owner's own AI (MemberAi) connected as the project's builder
 *   php scripts/tenant.php --task=SLUG --id=ID --member=N [--agent=NAME] < prompt   an agent task in the tenant, its commits by member N
 *   php scripts/tenant.php --merge=SLUG --id=ID --member=N   merge a task branch (then the seeds), the merge by member N
 *   php scripts/tenant.php --discard=SLUG --id=ID         throw a task away
 *   php scripts/tenant.php --plan=SLUG --id=ID --member=N [--agent=NAME] < request   the builder's planner in the tenant
 *        (--task and --plan also take --out=FILE: the JSON result written there as well)
 *   php scripts/tenant.php --domain-add=SLUG --domain=HOST     another domain as its own site in the
 *                                                         container: DNS checked, TLS, the app's
 *                                                         conf/hosts/<HOST>.ini + database, routing
 *   php scripts/tenant.php --domain-remove=SLUG --domain=HOST  stop serving it (its data stays in the app)
 *   php scripts/tenant.php --handoff-finish=TOKEN  a Get-started hand-off's PLAN.md into its new project, then Phase 1
 *   php scripts/tenant.php --handoff-pending       (cron, every minute) Phase 1 for hand-offs whose app now has an agent
 *   php scripts/tenant.php --domains=SLUG
 *   php scripts/tenant.php --renew-certs                  renew custom domains' certificates due within
 *                                                         30 days (this machine's crontab, daily)
 *   php scripts/tenant.php --core-pin=SLUG|all             keep a container's pins of core's address current
 *                                                     (lib/CorePin.php): install the boot service and run it
 *   php scripts/tenant.php --status=SLUG
 *   php scripts/tenant.php --system=SLUG|all               system software its enabled plugins ask for (requires.system → TenantHost::SYSTEM_RECIPES: google-chrome, mosquitto)
 *   php scripts/tenant.php --terminal=SLUG|all             the app's builder terminal (runtime bin/terminal-bridge.php):
 *                                                         its key, its crontab line, the bridge started
 *   php scripts/tenant.php --fixspace=SLUG                 give a full container its disk back, when its owner asks (journal, apt,
 *                                                         superseded agent programs) and say what is left that is the app's own
 *   php scripts/tenant.php --space=SLUG                    the same report, clearing nothing
 *   (scripts/tkx: `tkx holistica fixspace` — a project by a few letters of its name)
 *   php scripts/tenant.php --browser=SLUG                  lend the app's agents a browser on the QA host and keep it lent (a build lends one itself while it runs; lib/TenantBrowser.php:
 *                                                         a tmux session browser-SLUG; lend again after a reboot)
 *   php scripts/tenant.php --browser-stop=SLUG             take it back
 *   php scripts/tenant.php --destroy=SLUG --yes           delete the container, stop serving
 *
 * Lending Tiknix's own connections (lib/TenantShare.php):
 *   php scripts/tenant.php --share=SLUG --connector=mailgun [--bind=core.mail]   into the app's store, bound
 *   php scripts/tenant.php --unshare=SLUG --connector=mailgun                    the shared rows and bindings go
 */

if (php_sapi_name() !== 'cli') { http_response_code(403); exit("cli only\n"); }
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/vendor/autoload.php';
new \app\Bootstrap();

use app\TenantApp;
use app\TenantHost;

$argvRest = [];
$dd = array_search('--', $argv, true);
if ($dd !== false) { $argvRest = array_slice($argv, $dd + 1); $argv = array_slice($argv, 0, $dd); $_SERVER['argv'] = $argv; }
$o = getopt('', ['build-template', 'new-app:', 'name:', 'member:', 'create:', 'provision:', 'publish:', 'up:', 'ssh:', 'clitool:', 'task:', 'merge:', 'discard:', 'id:', 'root', 'status:', 'destroy:', 'yes', 'domain:', 'plan:', 'member:', 'out:', 'agent:', 'domain-add:', 'domain-remove:', 'domains:', 'renew-certs', 'core-pin:', 'share:', 'unshare:', 'terminal:', 'fixspace:', 'space:', 'resolve:', 'browser:', 'browser-stop:', 'system:', 'audit:', 'browser-mcp:', 'connector:', 'bind:', 'handoff-finish:', 'handoff-pending', 'your-ai:']);

function done(array $r, string $what): void {
    if (!empty($r['steps'])) foreach ($r['steps'] as $s) echo "  {$s}\n";
    if (!empty($r['step'])) echo "  {$r['step']}\n";
    if (!empty($r['output'])) echo rtrim($r['output']) . "\n";
    if (!$r['ok']) { fwrite(STDERR, "ERROR {$what}: " . ($r['error'] ?? 'failed') . "\n"); exit(1); }
    echo "# {$what}: ok\n";
}
function inst(string $slug): object {
    $r = TenantHost::instance($slug);
    if (!$r['ok']) { fwrite(STDERR, "ERROR {$r['error']}\n"); exit(1); }
    return $r['inst'];
}
function domain(array $o): string {
    $d = strtolower(trim((string) ($o['domain'] ?? '')));
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) { fwrite(STDERR, "ERROR --domain=HOST is required (e.g. myapp.tiknix.com)\n"); exit(2); }
    return $d;
}

if (isset($o['your-ai'])) {
    // The project owner's own AI (MemberAi), connected to the app as its builder. Run after a new project's container is up.
    $inst = inst((string) $o['your-ai']);
    $conn = \app\MemberAi::chosen((int) $inst->memberId);
    if ($conn === null) { echo "# your-ai: the owner has not connected an AI yet; the project's dashboard says so\n"; exit(0); }
    $r = \app\MemberAi::share($inst, $conn);
    done(['ok' => $r['ok'], 'error' => $r['message'], 'output' => $r['ok'] ? $r['message'] : ''], 'your AI on ' . $inst->slug);
    exit(0);
}
if (isset($o['build-template'])) { done(TenantHost::buildTemplate(), 'tenant template'); exit(0); }
if (isset($o['new-app'])) {
    $name = trim((string) ($o['name'] ?? ''));
    if ($name === '') { fwrite(STDERR, "ERROR --name is required\n"); exit(2); }
    done(TenantApp::create((string) $o['new-app'], $name, (int) ($o['member'] ?? 1)), 'new app ' . $o['new-app']);
    exit(0);
}
if (isset($o['create']))    { done(TenantHost::create(inst($o['create'])), 'container for ' . $o['create']); exit(0); }
if (isset($o['provision'])) { done(TenantHost::provision(inst($o['provision']), domain($o)), 'provision ' . $o['provision']); exit(0); }
if (isset($o['publish']))   { done(TenantHost::publish(inst($o['publish']), domain($o)), 'publish ' . $o['publish']); exit(0); }
if (isset($o['up'])) {
    $i = inst($o['up']); $d = domain($o);
    if ((int) $i->ctVmid <= 0) done(TenantHost::create($i), 'container');
    done(TenantHost::provision($i, $d), 'provision');
    done(TenantHost::publish($i, $d), 'publish');
    exit(0);
}
if (isset($o['ssh'])) {
    if (!$argvRest) { fwrite(STDERR, "ERROR give the command after --\n"); exit(2); }
    // Forward our stdin when something is piped in (a file, a prompt); a terminal is not read.
    $stdin = posix_isatty(STDIN) ? null : (string) stream_get_contents(STDIN);
    [$code, $out] = TenantHost::ssh(inst($o['ssh']), isset($o['root']) ? 'root' : 'app', implode(' ', array_map('escapeshellarg', $argvRest)), $stdin);
    echo $out;
    exit($code);
}
if (isset($o['clitool'])) {
    // The app's CLI in its own home: e2e suites and operators reach a tenant's clitool through this.
    $cmd = 'cd /srv/app && php scripts/clitool.php ' . implode(' ', array_map('escapeshellarg', $argvRest));
    [$code, $out] = TenantHost::ssh(inst($o['clitool']), 'app', $cmd);
    echo $out;
    exit($code);
}
if (isset($o['task']) || isset($o['plan']) || isset($o['audit']) || isset($o['merge']) || isset($o['discard'])) {
    $id = (string) ($o['id'] ?? '');
    if ($id === '') { fwrite(STDERR, "ERROR --id=TASK is required\n"); exit(2); }
    if (isset($o['task'])) {
        $prompt = posix_isatty(STDIN) ? '' : (string) stream_get_contents(STDIN);
        $r = TenantHost::task(inst($o['task']), $id, $prompt, TenantHost::author((int) ($o['member'] ?? 0)), 1800, (string) ($o['agent'] ?? ''));
    } elseif (isset($o['plan'])) {
        $request = posix_isatty(STDIN) ? '' : (string) stream_get_contents(STDIN);
        $r = TenantHost::plan(inst($o['plan']), $id, $request, (int) ($o['member'] ?? 0), 1800, (string) ($o['agent'] ?? ''));
    } elseif (isset($o['audit'])) {
        $brief = posix_isatty(STDIN) ? '' : (string) stream_get_contents(STDIN);
        $r = TenantHost::audit(inst($o['audit']), $id, $brief, (string) ($o['browser-mcp'] ?? ''), 1800, (string) ($o['agent'] ?? ''));
    } elseif (isset($o['merge'])) {
        $r = TenantHost::mergeTask(inst($o['merge']), $id, TenantHost::author((int) ($o['member'] ?? 0)));
    } else {
        $r = TenantHost::discardTask(inst($o['discard']), $id);
    }
    $json = json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    // --out: the result as a file too — a builder session (TenantBuilder::launch) reads it
    // when the session has ended. Written whole, then renamed: a reader never sees half.
    if (isset($o['out'])) {
        $out = (string) $o['out'];
        if (file_put_contents($out . '.tmp', $json) === false || !rename($out . '.tmp', $out)) { fwrite(STDERR, "ERROR could not write {$out}\n"); exit(1); }
    }
    echo $json;
    exit(!empty($r['ok']) ? 0 : 1);
}
// The rest of a Get-started hand-off, once the new project's container is up (ProvisionService
// runs it right after --up): PLAN.md committed into the app, then Phase 1 (lib/PlanHandoff.php).
// Every minute (cron): hand-offs waiting for their app's agent start Phase 1 once it is signed in.
if (isset($o['handoff-pending'])) {
    foreach (\app\PlanHandoff::resumeWaiting() as $t => $what) echo date('c'), " handoff {$t}…: {$what}\n";
    exit(0);
}
if (isset($o['handoff-finish'])) {
    $r = \app\PlanHandoff::finish((string) $o['handoff-finish']);
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(!empty($r['ok']) ? 0 : 1);
}
// Other domains, each its own site in the project's container (lib/TenantDomains.php).
if (isset($o['domain-add']))    { done(\app\TenantDomains::add(inst($o['domain-add']), domain($o)), 'domain ' . domain($o) . ' for ' . $o['domain-add']); exit(0); }
if (isset($o['domain-remove'])) { done(\app\TenantDomains::remove(inst($o['domain-remove']), domain($o)), 'domain ' . domain($o) . ' removed from ' . $o['domain-remove']); exit(0); }
// The service that keeps a container's pins of core's address current (lib/CorePin.php): one app, or every one.
if (isset($o['core-pin'])) {
    $lines = $o['core-pin'] === 'all' ? \app\CorePin::sweep() : [$o['core-pin'] . ': ' . \app\CorePin::install(inst($o['core-pin']))];
    foreach ($lines as $l) echo $l, "\n";
    exit(array_filter($lines, fn($l) => str_starts_with($l, 'ERROR')) ? 1 : 0);
}
if (isset($o['renew-certs'])) { echo '[' . date('c') . "]\n"; done(\app\TenantDomains::renewAll(), 'certificate renewal'); exit(0); }
if (isset($o['domains'])) {
    $i = inst($o['domains']);
    echo "main site: {$i->ctDomain}\n";
    foreach (\app\TenantDomains::of($i) as $d) echo "own site:  {$d}\n";
    exit(0);
}
if (isset($o['system'])) {
    // System software the app's enabled plugins need (TenantHost::system — pdf → Google Chrome).
    $slugs = $o['system'] === 'all'
        ? array_values(array_map(fn($b) => (string) $b->slug, \app\Bean::find('instance', "status = 'active' AND ct_ip IS NOT NULL AND ct_ip <> '' ORDER BY ct_vmid")))
        : [(string) $o['system']];
    $failed = 0;
    foreach ($slugs as $slug) {
        echo "{$slug}\n";
        $r = TenantHost::system(inst($slug));
        foreach ($r['steps'] ?? [] as $st) echo "  {$st}\n";
        if (!$r['ok']) { $failed++; fwrite(STDERR, "ERROR system for {$slug}: {$r['error']}\n"); }
    }
    exit($failed ? 1 : 0);
}
if (isset($o['resolve'])) {
    // The one project a few typed letters mean (tkx): its exact slug, else the only one whose slug or name contains them.
    $q = strtolower(trim((string) $o['resolve']));
    $all = array_values(\app\Bean::find('instance', "status = 'active' AND ct_ip IS NOT NULL AND ct_ip <> '' ORDER BY slug"));
    $hit = array_values(array_filter($all, fn($i) => strtolower((string) $i->slug) === $q));
    if (!$hit) $hit = array_values(array_filter($all, fn($i) => $q !== '' && (str_contains(strtolower((string) $i->slug), $q) || str_contains(strtolower((string) $i->displayName), $q))));
    if (count($hit) === 1) { echo $hit[0]->slug, "\n"; exit(0); }
    fwrite(STDERR, $hit ? "'{$q}' could be: " . implode(', ', array_map(fn($i) => (string) $i->slug, $hit)) . " — type more of it\n"
                        : "no project matches '{$q}'. Projects: " . implode(', ', array_map(fn($i) => (string) $i->slug, $all)) . "\n");
    exit(2);
}
if (isset($o['fixspace']) || isset($o['space'])) {
    // Give a full container its disk back (TenantHost::fixSpace), or only measure it (--space).
    $fix = isset($o['fixspace']);
    $i = inst((string) ($fix ? $o['fixspace'] : $o['space']));
    $r = TenantHost::fixSpace($i, !$fix);
    if (!$r['ok']) { fwrite(STDERR, "ERROR {$r['error']}\n"); exit(1); }
    $gb = fn(int $mb) => $mb >= 1024 ? round($mb / 1024, 1) . ' GB' : $mb . ' MB';
    $pct = fn(int $free) => $r['size_mb'] > 0 ? (int) round(100 - $free * 100 / $r['size_mb']) : 0;
    echo "{$i->slug} — a {$gb($r['size_mb'])} disk\n";
    if ($fix) {
        echo "  before: {$gb($r['before_mb'])} free ({$pct($r['before_mb'])}% used)\n";
        foreach ($r['steps'] as $st) echo '  cleared ' . $st['what'] . ': ' . ($st['freed_mb'] > 0 ? $gb($st['freed_mb']) : 'nothing to clear') . ($st['note'] !== '' ? " ({$st['note']})" : '') . "\n";
        echo "  after:  {$gb($r['after_mb'])} free ({$pct($r['after_mb'])}% used) — " . $gb(max(0, $r['after_mb'] - $r['before_mb'])) . " given back\n";
    } else {
        echo "  {$gb($r['before_mb'])} free ({$pct($r['before_mb'])}% used); nothing was cleared (--fixspace clears)\n";
    }
    if ($r['left']) {
        echo "  still large, and the app's own — not touched:\n";
        foreach ($r['left'] as $l) echo "    {$gb($l['mb'])}  {$l['what']}" . ($l['note'] !== '' ? " ({$l['note']})" : '') . "\n";
    }
    exit(0);
}
if (isset($o['browser']) || isset($o['browser-stop'])) {
    // Lend ONE app a browser for its agents (lib/TenantBrowser.php), or take it back.
    $lend = isset($o['browser']);
    $i = inst((string) ($lend ? $o['browser'] : $o['browser-stop']));
    $r = $lend ? \app\TenantBrowser::keep($i) : \app\TenantBrowser::takeBack($i);
    foreach ($r['steps'] ?? [] as $st) echo "  {$st}\n";
    if (!$r['ok']) { fwrite(STDERR, "ERROR browser for {$i->slug}: {$r['error']}\n"); exit(1); }
    exit(0);
}
if (isset($o['terminal'])) {
    // One app, or every app in a container: the same steps each (TenantHost::terminal).
    $slugs = $o['terminal'] === 'all'
        ? array_values(array_map(fn($b) => (string) $b->slug, \app\Bean::find('instance', "status = 'active' AND ct_ip IS NOT NULL AND ct_ip <> '' ORDER BY ct_vmid")))
        : [(string) $o['terminal']];
    $failed = 0;
    foreach ($slugs as $slug) {
        echo "{$slug}\n";
        $r = TenantHost::terminal(inst($slug));
        foreach ($r['steps'] ?? [] as $st) echo "  {$st}\n";
        if (!$r['ok']) { $failed++; fwrite(STDERR, "ERROR terminal for {$slug}: {$r['error']}\n"); }
    }
    exit($failed ? 1 : 0);
}
if (isset($o['status'])) {
    $i = inst($o['status']);
    echo "slug {$i->slug}  container " . ((int) $i->ctVmid ?: '-') . "  ip " . ($i->ctIp ?: '-') . "  domain " . ($i->ctDomain ?: '-') . "\n";
    if ((int) $i->ctVmid > 0) {
        [$code, $out] = TenantHost::ssh($i, 'app', 'cd /srv/app && git log --oneline -1 && cat .release 2>/dev/null; php -r \'require "vendor/autoload.php"; echo "runtime ", \app\InstanceUpdate::installedRuntime(getcwd())["version"] ?? "?", "\n";\'', null, 30);
        echo $code === 0 ? $out : "  ssh failed ({$code}): {$out}";
    }
    exit(0);
}
if (isset($o['share']) || isset($o['unshare'])) {
    // --share=SLUG --connector=mailgun [--bind=core.mail,…]  |  --unshare=SLUG --connector=mailgun
    $type = (string) ($o['connector'] ?? '');
    if ($type === '') { fwrite(STDERR, "ERROR --connector=TYPE is required (shareable: " . implode(', ', array_keys(\app\TenantShare::SHAREABLE)) . ")\n"); exit(2); }
    if (isset($o['share'])) {
        $bind = array_values(array_filter(array_map('trim', explode(',', (string) ($o['bind'] ?? '')))));
        done(\app\TenantShare::share(inst($o['share']), $type, $bind), "share {$type} with {$o['share']}");
    } else {
        done(\app\TenantShare::unshare(inst($o['unshare']), $type), "unshare {$type} from {$o['unshare']}");
    }
    exit(0);
}
if (isset($o['destroy'])) {
    if (!isset($o['yes'])) { fwrite(STDERR, "ERROR destroying a project deletes its container, its origin and its registry row (archived first to secure/archives); add --yes\n"); exit(2); }
    // The same teardown as deleting it on the Projects page (ProvisionService::delete →
    // deleteTenant): archives, container, every domain, origin, workspace, tasks, registry row.
    $i = inst($o['destroy']);
    $svc = new \app\ProvisionService();
    $r = $svc->delete((int) $i->memberId, ['id' => (int) $i->id, 'confirm' => $svc->confirmPhrase((string) $i->slug)]);
    done(['ok' => !empty($r['ok']), 'steps' => $r['steps'] ?? [], 'error' => $r['error'] ?? ''], 'destroy ' . $o['destroy']);
    exit(0);
}
fwrite(STDERR, "usage: see the header of scripts/tenant.php\n");
exit(2);
