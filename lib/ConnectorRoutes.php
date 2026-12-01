<?php
/**
 * ConnectorRoutes — where core sent each company's connection, for a provider whose app is the
 * platform's (QuickBooks). Core keeps no token: only "company 4620… of QuickBooks went to project
 * 137" (seed 52, connectorroute). It answers two questions the provider cannot:
 *
 *   which project?   a webhook names the company only (Intuit's realmId) — forCompany()
 *   may it renew?    a project renews only a company it connected through core — allows(),
 *                    and only so often — countRenewal()
 *
 * Recorded when core pushes a connection into a project (Connections::upsertConnection); forgotten
 * when the project, asked about a company's changes, says it no longer has it (QuickbooksWebhook).
 */

namespace app;

class ConnectorRoutes {
    /** The providers whose connections core routes (their app, and so their secret, is the platform's). */
    public const ROUTED = ['quickbooks'];
    /** Renewals one project may ask for one company in an hour. A connection needs one an hour. */
    public const RENEWALS_PER_HOUR = 20;

    public static function routed(string $connector): bool { return in_array(strtolower($connector), self::ROUTED, true); }

    /**
     * A connection was pushed into a project: remember which company went where (no token) — the project AND the domain
     * it was connected on ($site; '' = the main domain). Each domain of an app keeps its own connections, so the company's
     * change notices must go to that domain: the main domain would answer "not mine", and the route would be forgotten.
     */
    public static function record(int $instanceId, string $connector, string $env, string $company, int $remoteRef, string $site = ''): void {
        if (!self::routed($connector)) return;
        if ($instanceId <= 0 || trim($company) === '') throw new \InvalidArgumentException("ConnectorRoutes: a {$connector} connection needs its project and its company to be routed");
        $site = strtolower(trim($site));
        $r = Bean::findOne('connectorroute', 'instance_ref = ? AND connector = ? AND company_eid = ? AND site = ?', [$instanceId, $connector, $company, $site]) ?? Bean::dispense('connectorroute');
        if (!$r->id) { $r->instanceRef = $instanceId; $r->connector = $connector; $r->companyEid = $company; $r->site = $site; $r->createdAt = date('Y-m-d H:i:s'); $r->renewCount = 0; $r->renewWindow = ''; }
        $r->environment = $env; $r->remoteRef = $remoteRef;
        Bean::store($r);
    }

    /** Did this project connect this company through core? */
    public static function allows(int $instanceId, string $connector, string $company): bool {
        return $company !== '' && (bool) Bean::findOne('connectorroute', 'instance_ref = ? AND connector = ? AND company_eid = ?', [$instanceId, $connector, $company]);
    }

    /** Count one renewal; false when this project has asked too often this hour for this company. */
    public static function countRenewal(int $instanceId, string $connector, string $company): bool {
        $r = Bean::findOne('connectorroute', 'instance_ref = ? AND connector = ? AND company_eid = ?', [$instanceId, $connector, $company]);
        if (!$r) return false;
        $hour = date('Y-m-d H:00:00');
        if ((string) $r->renewWindow !== $hour) { $r->renewWindow = $hour; $r->renewCount = 0; }
        if ((int) $r->renewCount >= self::RENEWALS_PER_HOUR) return false;
        $r->renewCount = (int) $r->renewCount + 1;
        Bean::store($r);
        return true;
    }

    /**
     * Where this company's changes go: each project and domain that connected it ('' = that project's main domain).
     * @return array<int, array{instance:int, site:string}>
     */
    public static function forCompany(string $connector, string $company): array {
        return array_map(fn($r) => ['instance' => (int) $r['instance_ref'], 'site' => (string) $r['site']],
            Bean::getAll('SELECT instance_ref, site FROM connectorroute WHERE connector = ? AND company_eid = ? ORDER BY id', [$connector, $company]));
    }

    /**
     * That domain of the project no longer has this company: stop sending it its changes. Only that domain's route goes;
     * another domain of the same project that connected the company keeps its own (and the project's renewals with it).
     */
    public static function forget(int $instanceId, string $connector, string $company, string $site = ''): void {
        foreach (Bean::find('connectorroute', 'instance_ref = ? AND connector = ? AND company_eid = ? AND site = ?', [$instanceId, $connector, $company, strtolower(trim($site))]) as $r) Bean::trash($r);
    }
}
