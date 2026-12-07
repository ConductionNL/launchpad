# Design: announcement-cards-without-media

Opt-in content flag, default keeps the band, so every page that uses cards today renders unchanged. Chip colours use
`--color-primary-element-light` / `--color-primary-element-light-text`; no hardcoded colours. The meta line reuses
`publishedDayLabel`, the same day label as compact rows.
