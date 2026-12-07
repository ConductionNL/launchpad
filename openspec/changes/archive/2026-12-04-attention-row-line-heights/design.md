# Design
CSS custom properties, the way the widget already exposes `--cn-attention-list-offset-top` and
`--cn-attention-title-color`; only `--cn-*` names pass a placement's cssVars. The line heights use `var()` without a
fallback: an unset variable makes the declaration invalid at computed-value time, and `line-height` is inherited, so it
inherits exactly as before. White space falls back to `nowrap`. The title and reason are flex items of a column, so
both are blocks and their own line height sets the row height. No props, no template change.
