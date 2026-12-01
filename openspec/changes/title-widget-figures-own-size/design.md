# Design: title-widget-figures-own-size

- `.lp-title-widget .lp-title-widget__figures { width: auto; height: auto; min-height: 0; flex: none }` (specificity
  over CnHeaderWidget's `.cn-header-widget`).
- `:deep(.cn-header-widget__content) { display: none }` inside the figures: the title widget passes
  `{ plain: true, title: '', showDate: false, greeting: false }`, so that column is always empty here.
- The figuresWrap `align-self: auto` rule gets the same lift so it still overrides `flex-end`.
