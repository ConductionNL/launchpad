# Proposal: embed-refusal-page

## Why

Scenario 6.8 (embedded-analytics) says a host page that renders an embed with a forged, expired or revoked token gets
the refusal from the SDK. Live (NC 34.0.7 + PostgreSQL 16, found by the coverage lane in launchpad#4070) the render route
answered the iframe with a bare 401 JSON body. No page ran in the iframe, nothing answered the SDK's init, and
`LaunchPadEmbed.render()` rejected only on its timeout ("did not answer launchpad-embed:init in time"), without the
refusal's code.

## What changes

- When a browser loads the render route as a frame or a page (`Sec-Fetch-Dest: iframe|frame|document`, or an Accept
  that asks for `text/html` first without fetch metadata) and the token is refused, `EmbedTokenMiddleware` answers
  with the refusal's status and headers and a tiny page (`templates/embed-refused.php`): one line ("This content cannot
  be shown on this website.", an existing string) and the refusal's code and message. Any page may frame it; it holds
  nothing of the subject.
- `src/embed-refused.js` (entry `launchpad-embed-refused`) answers the SDK's `launchpad-embed:init` with
  `launchpad-embed:error`, the init's nonce, the code and the message, only to its parent at the origin that asked. The
  SDK already rejects a pending request on that message with `err.code`.
- API clients and the `/data` route keep the JSON refusal unchanged.

## Impact

`lib/Service/Embed/EmbedRefusalPage.php` (new), `lib/Middleware/EmbedTokenMiddleware.php`, `templates/embed-refused.php`,
`src/embed-refused.js`, `webpack.config.js`. No new strings, no SDK change.
