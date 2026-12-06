# Design

- The address comes from the server, which already builds each row's link from the same setting, so the widget never
  guesses it. The JS service keeps only an absolute http(s) `listUrl`.
- The link travels through the existing `header` event (it already carries `note` and `count`), so no new event or
  prop is needed. The placement's own `content.headerLink` wins, so a configured link is never replaced.
- The reported link uses the default `footer` placement: the card foot under a rule, as LpToday draws it.
- A payload without `link` clears a reported one, like `note` and `count`.
