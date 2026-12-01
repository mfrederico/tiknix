# The `tiknix` Shopify app's configuration

`shopify.app.toml` is the configuration of the Shopify app core connects stores through (the app whose client id is in
`conf/shopify.ini`). Shopify holds the live copy; this file is what we deploy to it.

**Run the Shopify CLI from this folder only.** The CLI reads every folder below the one it runs in: started from the
`tiknix` root or a home directory, it finds other apps' web configurations and refuses.

```
cd shopify-app
shopify app config link --client-id=<conf/shopify.ini client_id>   # once per machine: ties this folder to the app
shopify app deploy                                                  # a new app version with this file, released
```

## Network access (required from 2026-12-08)

The app has `write_themes`, so Shopify requires `[network_access] allowed_sources`: every server storefront code may
load from or send to. `https://*.tiknix.com` covers Tiknix and every app built on it (partsdna's theme snippets,
Viewpoint's tag). A Tiknix app whose storefront code calls a custom domain needs that domain added here by name,
then a deploy. A merchant's own custom app (a store connected with its own app key) declares its own.
https://shopify.dev/docs/apps/build/security/storefront/declare-network-access

`.shopify/` is the CLI's local state and stays out of git.
