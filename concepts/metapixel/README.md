# Meta Pixel

Measures what Facebook and Instagram ads bring to a site, without sending anything to Meta before a visitor agrees.

- **Connect it:** Connections, Marketing, Meta Pixel. Paste the Pixel ID from Meta Events Manager (a number of about 15 digits).
  Each site of an app has its own.
- **It waits for a yes.** The Pixel loads only while the Cookie consent plugin is asking visitors (not just watching), and only
  for a visitor who said yes to Marketing. Admins are never counted.
- **What it sends:** a page view on each page, `CompleteRegistration` when someone makes an account, and any event the app
  adds (`Pixel::event('Lead')`). Nothing about the person: no advanced matching, no email or phone, and no `<noscript>` image.
- **Events wait:** an event from the server (a form sent, then a redirect) is kept in the visitor's session and goes out on
  their next page, only after a yes. A no, or an admin, drops it.

Server-side events (Meta's Conversions API) need an access token and are not part of this plugin.
