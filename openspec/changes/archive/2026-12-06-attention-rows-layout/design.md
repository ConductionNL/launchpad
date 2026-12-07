# Design

- The mark is its own `aria-hidden` span (4px, `align-self: stretch`, min 40px) so it is as tall as the row's
  content, not the row's padding; colours as the existing edge: `--color-error`, `--color-warning`,
  `--color-border-dark`. Square (no radius), per the accent-border ban.
- Row: flex, wrap, `align-items: center`, gap 10px 16px, padding 14px 0 (board values); text `flex: 1 1 320px`.
- The rule between rows uses `--launchpad-attention-rule-color` (as the list layout), falling back to `--color-border`.
- The app chip and the action keep their existing classes, so the sets' chip styling (baarn square tag) applies.
- Severity colour and item texts on the demo come from the seed data (not changed here).
