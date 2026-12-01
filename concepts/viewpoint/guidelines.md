Page analytics the app keeps for itself, collected by the Tiknix Viewpoint service (viewpoint.tiknix.com): pages, time on
page, scroll depth, clicks with where they landed, sampled pointer movement, and named events. Classes
`app\concepts\viewpoint\{Client, Tracker}`; controller `Viewpoint` (`/viewpoint`, admins: the numbers; `/viewpoint/heat`: each page's heat map, the elements clicked most and how far down people read; `/viewpoint/settings`:
what is recorded). The plugin adds its own admin menu entry. No cookies, no IP addresses, never what is typed.

### When it records

The tag goes on a page only for a visitor who said yes to Statistics while the consent plugin is asking (enforce), never for an
admin, and only after an admin has opened `/viewpoint` once (that sets the site up with the service). While consent only
watches, nobody is recorded: say so rather than promising numbers. Never add the tracker's `<script>` by hand.

### Events from the app's own pages

```html
<a href="/pricing" data-vp-event="hero_pricing" data-vp-plan="family">See prices</a>   <!-- a click with a name and data -->
<img src="…" data-vp-view="hero-photo">          <!-- name an image view;  data-vp-view="off" leaves one out -->
<div data-vp-ignore>…</div>                      <!-- nothing inside is recorded: no clicks, no text, no movement -->
<script>if (window.Viewpoint) Viewpoint.track('signup', { plan: 'family' })</script>
```

`window.Viewpoint` exists only for a visitor being recorded: always guard with `if (window.Viewpoint)`. An event name is
lowercase letters, digits and `_ . : -`, at most 64; its data a small object (2 KB). Never put a name, an email or anything else
about a person in an event. Link and button clicks, form sends, scroll depth and image views are recorded by themselves.
