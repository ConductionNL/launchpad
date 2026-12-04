# Design: title-widget-figures-own-size

- `.lp-title-widget .lp-title-widget__figures { width: auto !important; height: auto !important }`: CnHeaderWidget writes
  `width: 100%; height: 100%` inline on its root (and `display: flex` on its text column), so only !important wins.
- `:deep(.cn-header-widget__content) { display: none }` inside the figures: the title widget passes
  `{ plain: true, title: '', showDate: false, greeting: false }`, so that column is always empty here.
- The figuresWrap `align-self: auto` rule gets the same lift so it still overrides `flex-end`.
