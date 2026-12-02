<?php
/**
 * controlplane.php — wires the CONTROL PLANE's knowledge into the runtime's extension points
 * (RUNTIME-SPLIT-MAP.md step 2). Loaded by core's composer.json "files" (never by an app
 * built on the runtime): the runtime names a slot, the control plane fills it here, and no
 * runtime file ever names a control-plane class.
 */

// AgentState: adopt a Claude login from another project of the same member.
// Read with a plain PDO against core's registry on purpose — called from CLIs whose RedBean
// connection points at an instance's tasks db (see AgentState::adoptableFrom).
\app\AgentState::$otherProjectDirs = static function (int $memberId): array {
    $dirs = [];
    try {
        $pdo = new \PDO('sqlite:' . \app\Paths::root() . '/database/tiknix.db');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $st = $pdo->prepare('SELECT slug, app FROM instance WHERE member_id = ?');
        $st->execute([$memberId]);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $dirs[] = \Model_Instance::dirForSlug((string) $row['slug'], (string) ($row['app'] ?: 'tiknix'));
        }
    } catch (\Throwable $e) {
        // "Nothing to adopt" and "could not look" are different answers; this one means the
        // member will be asked to /login again, so say why.
        error_log('ERROR AgentState: could not read the instance registry to adopt an existing login (' . \app\Paths::root() . '/database/tiknix.db): ' . $e->getMessage());
    }
    return $dirs;
};

// ProjectTarget: on the control plane, "the project these pages act on" is the member's
// SELECTED project (ProjectContext), null when none is chosen.
\app\ProjectTarget::$resolver = static function (int $memberId): ?array {
    $inst = \app\ProjectContext::current($memberId);
    if ($inst === null) return null;
    $m = $inst->box();
    return [
        'id'   => (int) $inst->id,
        'slug' => (string) $inst->slug,
        'name' => (string) ($inst->displayName ?? '') !== '' ? (string) $inst->displayName : (string) $inst->slug,
        'dir'  => $m->dir(),
        'url'  => $m->url(),
        'here' => false,
    ];
};

// Member::closeaccount — deprovision every project the member owns (reports, never aborts).
\app\Member::$onClose = static fn(int $memberId): array => (new \app\ProvisionService())->deleteAllForMember($memberId);

// Dashboard — the plan/billing tile (project count against the tier's cap).
\app\Dashboard::$billingCard = static fn(int $memberId): ?array => \app\ProjectQuota::snapshot($memberId);

// Contact — on the platform a signed-in member's "contact" is the support desk (Helpdesk).
\app\Contact::$memberDesk = '/helpdesk';

// Mcp — the gateway's X-Tiknix-Project scope, and the broker's read of an instance's connection.
\app\Mcp::$projectScope = static function (string $slug, int $memberId, bool $withApiKey): array {
        if (!$withApiKey || $memberId <= 0) throw new \RuntimeException('a project scope needs an API-key caller.');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $slug)) throw new \RuntimeException("'{$slug}' is not a project slug.");
        $inst = \app\Bean::findOne('instance', 'slug = ? AND status = ?', [$slug, 'active']);
        if (!$inst || !$inst->id) throw new \RuntimeException("no active project '{$slug}'.");
        if (!\app\ProjectContext::canAccess($memberId, $inst)) throw new \RuntimeException("member {$memberId} cannot access project '{$slug}'.");
        $dir = $inst->box()->dir();
        if (!is_dir($dir)) throw new \RuntimeException("project '{$slug}' has no directory at {$dir}.");
        return ['id' => (int) $inst->id, 'slug' => $slug, 'dir' => $dir];
    };
\app\Mcp::$brokerConnection = static fn(int $instanceId, string $type, string $env, ?string $account) => \app\InstanceConnections::forInstall($instanceId, $type, $env, $account);

// Leads — the lead list shows each address's sign-up invitation state and offers an invite.
\app\Leads::$inviteStates = static fn(): array => \app\Invites::leadStates();
\app\Leads::$invite = static fn(object $lead, object $by): array => \app\Invites::inviteLead($lead, $by);

// Auth — after login, a Get-started plan waiting to be claimed; card-on-file sign-up.
\app\Auth::$afterLogin = static fn(): ?string => \app\PlanHandoff::afterLoginTarget();
\app\Auth::$registerVia = static function (string $email, string $password, string $first, string $last, string $username): ?array {
    if (!\app\SignupFlow::enabled()) return null;
    $started = \app\SignupFlow::start($email, $password, $first, $last, $username);
    if (!$started['ok']) return ['error' => $started['error']];
    // The token identifies which signup came back; it authorises nothing on its own,
    // because completion still turns on what the billing service says.
    return ['redirect' => '/signup/complete?token=' . urlencode($started['token'])];
};

// Google sign-in — a new member is a billing subject like any other: register their tenant.
\app\plugins\GoogleAuth::$onNewMember = static function (int $memberId): void {
    \app\SignupFlow::ensureTenantFor($memberId);
    \app\SignupFlow::welcome($memberId);
};
// The sign-up form: a new member gets what every member of Tiknix gets (the Builder and Deploy).
\app\Auth::$onNewMember = static fn(int $memberId) => \app\SignupFlow::welcome($memberId);

// A reply to one of the Builder's emails, or a message to a project's Ask address: acted on as if
// typed into that project's Ask — only from an address the conversation was sent to (app\BuilderMail).
\app\Webhook::$onReply[] = [\app\BuilderMail::class, 'reply'];

// Intuit's QuickBooks notices for every company connected through the platform's Intuit app: routed by
// company to the project that connected it, through its own door (app\QuickbooksWebhook).
\app\Webhook::$handlers['quickbooks'] = [\app\QuickbooksWebhook::class, 'handle'];

// Tiknix's own agents (the AI agents page here, ROOT only — seed 34) run Tiknix's own tooling:
// QA Testing, and pipelines of this install. Their keys are the platform's money, so no builder
// verb may ever run on them — a task, plan, audit, terminal or merge asked of this install is
// refused before a credential is looked at. Projects build in their containers, on their agents.
\app\AgentTask::$platformOnly = "tiknix.com's agents are for Tiknix's own tooling and never build a project: "
    . 'a project is planned and built in its own container, on the agents of its own AI agents page.';

// Admin — quotas, free-project grants, plan tiers, billing tenant/lifecycle on the member screens.
\app\Admin::$memberExtension = new \app\PlatformMemberAdmin();

// The page shell — projects, the project bar, the sidebar's project panel, Teams and Billing.
// The platform's pages beside the app (Chrome::$links), its shell, and its own parts of the
// dashboard and footer — what the runtime used to decide with is_core_install().
\app\Chrome::$links = [
    'projects'   => '/projects',
    // no 'docs': docs.tiknix.com is for developers; members get /help/start, the first project step by step
    'help'       => '/help',
    'fleet'      => '/fleet',
    'reports'    => '/projectreport',   // what every hosted app reports about itself
];
\app\Chrome::$omit = ['/connections'];   // the project panel offers them (chrome_navtop)
// The sidebar shows two things' pages: the selected project's (the panel) and Tiknix's own. The
// menu and the admin group say they are Tiknix's, or "Data" and "AI agents" read as the project's.
\app\Chrome::$menuHeading = 'Tiknix';
\app\Chrome::$adminHeading = 'Tiknix admin';
\app\Chrome::$copyright = 'ClickSimple LLC';
\app\Chrome::$mark = true;
\app\Member::$builderPrefs = true;
// The platform's grants (its sidecars, invitations) are offered here; an app's own (Ask for changes) are not.
\app\Feature::$platform = true;
// Notes on Tiknix itself (ROOT): they become change requests of the platform's own project, answered here, not through a broker.
\app\ChangeAsk::$local = static fn(string $method, string $path, ?array $body): array => \app\PlatformChanges::call($method, $path, $body);
// An agent's investigation of a support ticket waits on the ticket for a person (lib/SupportDraft.php).
\app\Contact::$extension = new \app\SupportDraft();
// tiknix.com's own Measurement ID: core's /connections is the hub for projects, so the plugin's page links to this one.
\Flight::set('concept.setup_url.googleanalytics', '/siteanalytics');
\Flight::set('concept.setup_url.metapixel', '/siteanalytics?for=metapixel');
// The consent plugin must never ask about, or block, the platform's own tools: pages here embed its sidecars.
\Flight::set('consent.needed', ['*.tiknix.com' => ['necessary', 'Tiknix tools', 'The builder and tools this platform runs.']]);
\app\Chrome::add('navTop', 'platform/chrome_navtop');
foreach (['prepare', 'bar', 'account', 'footer', 'dashboard', 'register', 'login'] as $__slot) \app\Chrome::add($__slot, "platform/chrome_{$__slot}");
unset($__slot);

// Messages to members (concepts/messaging 2.x, the client of the messaging service — Tiknix is a
// tenant of its own service, as instance "core"): Tiknix has no audiences of its own (an admin writes
// to everyone with that kind of message on), no digest, no phone numbers — only its two kinds of
// message and two nudges, one of them its own, "signed up but no project yet" (lib/MessagingNoProject.php).
// The nudges are made ONCE in the service, paused: an admin reads them on /messaging and switches them
// on. The plugin's classes autoload only after Concepts::boot; a CLI run (the hourly pipeline) never
// fires the start hook, so boot and register here, at load. Mailgun's events and replies go to the
// service's own webhook address (shown on /messaging), not to the runtime's /webhook/mailgun.
if (\app\Concepts::has('messaging')) {
    \app\Concepts::boot(\app\Paths::root());
    \app\concepts\messaging\Providers::register([
        'triggers'   => ['no_project_days' => \app\MessagingNoProject::class],
        'categories' => [
            ['technical', 'Technical notices', 'Changes to the platform that affect your projects: new runtime releases, a plugin you use, something you must act on', true, true, 'email'],
            ['marketing', 'News from Tiknix', 'What is new on Tiknix and what people build with it; a nudge when we have not seen you for a while', true, true, 'email,text'],
        ],
        'system' => [
            ['kind' => 'trigger', 'trigger_code' => 'no_project_days', 'trigger_days' => 7, 'cadence' => 'once', 'category' => 'reminders',
             'subject' => 'Your first app is one sentence away',
             'body_email' => "<p>Hi {first_name|there}, you signed up for Tiknix a week ago and have not started a project yet.</p>{content_html|}",
             'body_text' => "Hi {first_name|there}, you signed up for Tiknix a week ago and have not started a project yet.\n\n{content_text|}"],
            ['kind' => 'trigger', 'trigger_code' => 'inactive_days', 'trigger_days' => 30, 'cadence' => 'every_n_days', 'cadence_days' => 60, 'category' => 'marketing',
             'subject' => 'We have not seen you in a while, {first_name|friend}',
             'body_email' => "<p>Hi {first_name|there}, it has been a month since you last signed in to Tiknix. Your projects are where you left them.</p>{content_html|}",
             'body_text' => "Hi {first_name|there}, it has been a month since you last signed in to Tiknix. Your projects are where you left them.\n\n{content_text|}"],
        ],
    ]);
}
