Meta Pixel, one Pixel ID per site: press Set it up on this plugin's page. Class `app\concepts\metapixel\Pixel` puts Meta's Pixel on every page,
whichever layout drew it, only while the site is asking and only for a visitor who said yes to Marketing. Admins are not counted. Never write an
`fbq` snippet or the Pixel's `<noscript>` image by hand: it would load before a yes, and the consent plugin's policy would block it. To count an
event from a page: `if (window.fbq) fbq('track', 'Lead')` (`fbq` exists only for a visitor who said yes). From PHP, before a redirect:
`\app\concepts\metapixel\Pixel::event('Lead')` (check `Concepts::has('metapixel')` first): it goes out on the visitor's next page, only after a yes.
Use Meta's standard names (`Lead`, `Contact`, `Schedule`, `Purchase` with `value` and `currency`, …) for what ads should be optimised for; any other
name is a custom event. Never put a name, an email or anything about a person in an event. `CompleteRegistration` is sent by itself.
