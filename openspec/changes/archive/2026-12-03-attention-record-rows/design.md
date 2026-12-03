# Design

- All parsing stays in `widgetSource()` (attentionFeed.js): `recordTitle` non-empty text, `whenField` field-shaped
  (`[A-Za-z0-9_.]`), `whenPrecision` only `"day"`, `recordPath` path-shaped with `{field}` tokens and no `..`; it is
  prefixed with `/apps/<appId>` like `action.path`. Anything else is dropped, not failed.
- `checkSource()` carries them onto the entry; `expandToRecords()` puts `recordTitle` and `recordPath` to use and keeps
  `whenField`/`whenPrecision` on each item. A record path whose fields are not all filled falls back to the old link.
- `whenDate()` and `orderByWhen()` are pure helpers; the widget's `whenLabel()` uses `whenDate()`. Sorting is stable.
- `loadAttentionFeed({ appSources: false })` still calls the sources endpoint (it names the user for `@me`) but ignores
  its sources and invalid declarations.
- Values in the kvk seed are data: titles and meta lines come from the Pipelinq/Dossiq example set; where they differ
  from the board text that is seed data (lane KH), not this widget.
