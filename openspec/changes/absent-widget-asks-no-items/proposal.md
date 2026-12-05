# Proposal: absent-widget-asks-no-items

## Why

A board card of a Nextcloud widget the server does not have (the default
board's Mail card on an install without the Mail app) asked the dashboard
widget-items API v2 and then v1, both answering without the widget: two
requests in series at the end of every Workspace load (~190 ms each on the
reference stack) before the card showed its unavailable state. The card did
not know the widget is absent because `OCA.Dashboard` had no entry for it.

Also, the widget catalogue reached `OCA.Dashboard` only from the Workspace
view's boot, after the first cards had mounted, so those cards did not see the
declared `itemApiVersions` either (change `nc-widget-items-on-the-declared-api`).

## What

- `main.js` puts the page's widget catalogue on `OCA.Dashboard` before the app
  mounts.
- When no role allow-list narrows it (`allowedWidgets` is null), the catalogue
  is every widget the server has for the reader, so the bridge's `getWidget`
  answers an id outside it with `{ id, itemApiVersions: [] }`: nextcloud-vue's
  `CnNcWidgetWidget` then asks no items API and shows its unavailable state.
- With a role allow-list, or an empty catalogue, nothing changes.
