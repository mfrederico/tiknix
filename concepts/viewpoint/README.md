# Viewpoint (plugin)

The app's side of Viewpoint, Tiknix's page analytics service (`viewpoint.tiknix.com`, repository `viewpoint.tiknix`).

- `lib/Tracker.php` — boot: the admin menu entry, and the tracker tag on visitors' pages (only after a yes to Statistics
  while consent asks; never for admins; only once the site is set up).
- `lib/Client.php` — the service's API with the app's broker key; where the service is comes from core
  (`/brokerinfo/viewpoint`, answered when the project's owner has the `viewpoint` flag).
- `controls/Viewpoint.php` + `views/viewpoint/` — `/viewpoint` (the numbers) and `/viewpoint/settings` (what is recorded), admins.
- `seeds/01_ViewpointPermissions.php` — `viewpoint::*` for admins.

The service is consent-neutral; this plugin is where a Tiknix app's consent is kept to. A site that is not a Tiknix app loads
the tracker itself (`data-start="manual"` + `Viewpoint.start()` from its own banner).
