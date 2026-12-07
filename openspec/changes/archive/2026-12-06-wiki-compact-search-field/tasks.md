# Tasks

- [x] WikiPagesWidget: compact search field (form role search, hidden label, magnifier, placeholder)
- [x] CSS variables --wiki-pages-search-height / --wiki-pages-search-font-size with board defaults
- [x] vitest: compact field searches; default keeps the labelled text field
- [x] Measure LpToday (zuiddrecht style baarn): Wiki card field matches the board
  - 6 Dec 2026 (pipelinq overflow), NC 34.0.6 + PostgreSQL 16, launchpad development + this fix, thematiq development with baarn applied, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, compdiff (design-system main) LpToday `--lang en --ds baarn --width 1920` as pieter. Before: the field drew 34px high with 15px text against the board's 36/14, because Nextcloud's input rule (a long `:not()` chain) outranks the widget class and sets the clickable-area height, and thematiq's nldesign theme sets every field's font size with `!important`. The two declarations now carry `!important`; after: 36px, 14px, border 1px rgb(135,135,135), radius 0, magnifier, no flags on the field. Wiki card 0 flags.
