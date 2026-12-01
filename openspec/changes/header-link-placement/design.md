# Design
`WidgetWrapper.headerLink` passes `placement` through to `CnWidgetWrapper` when it is one of `footer`, `header`,
`title`; `CnWidgetWrapper` puts any value other than `footer` and `title` among the header actions, so `header` is the
right-of-title spot. The default stays `footer`, so LpToday and the zuiddrecht and frankendesk seeds are untouched.
The size, weight and chevron of the link are the token set's business (thematiq), not the seed's.

Decision to confirm: the news card's "Intranet" link points at launchpad itself (`/index.php/apps/launchpad/`); the
board links it to the intranet start page, which in the demo is launchpad.
