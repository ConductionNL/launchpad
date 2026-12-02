# Design

- Centring is one class on the widget root (`attention-widget--rows-centred`) setting `align-items: center` on the row;
  the row stays one `<a>`.
- `recordLine` is a small template filler in `attentionFeed.js`: nextcloud-vue's `fillTemplate` is not exported from the
  package. It supports only `{path}` and `{path|longdate}`; objects never print. A line in which no token was filled reads
  as none, so the source title stays the fallback.
- `widgetSource` carries `recordReason` only when it is set, so the source shape is unchanged without it.
