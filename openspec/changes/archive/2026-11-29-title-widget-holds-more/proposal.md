---
kind: spec
depends_on: []
chain: []
---

# Proposal: title-widget-holds-more

## Why

Ruben's review of 29 November 2026, launchpad item 74, on a screenshot of Today on the shared test instance after the
title widget landed (dashboard-title-widget):

- (a) More stood alone in a row above the grid. Decision 29 November ~21:00 CET: the More button belongs inside the
  title widget, at its top right, as board `launchpad/LpVandaag` draws it beside the greeting.
- (b) The top of the start page was chaos after the title repair: the welcome banner shorter than the tiles with its
  kicker clipped, Sendent and the weather pushed onto a second row and an empty area under the banner. The boards
  (LpVandaag, LpTitelWidget) put the title across the grid and then one row of equal height: banner, Conduction,
  Sendent, Nextcloud and the weather.
- (c) A dashboard with language versions showed its name twice: the language heading's `h2` above the title widget's
  `h1`.
- (d) The kind chip of the old page header (icon, personal, group, shared, opens first) became plain text in the
  subline.

## What changes

- **dashboard-title-widget**: the title widget holds the page's controls (More, and the period control when the
  dashboard has one) at its right, in the workspace and in the first paint; there is no action row above the grid
  any more (kiosk, share and embed still have no More). In description mode the kind of dashboard is a chip with its
  icon before the line, not text in it. A dashboard in the reader's language shows its translated name in the title
  widget and no second heading.
- **default-widget-bundle**: the start page's first row (banner, brand tiles, weather) is three rows high so the
  banner's kicker, greeting and date line fit; the seed, and a repair step for existing start pages, put it under the
  title widget in that order, moving only what is still where a seed or repair step put it.

## Impact

- Frontend: `TitleWidget.vue` (actions slot, chip), `headerActionsDock.js`, `Views.vue` (no page header row with a
  title widget, period control beside More), `DashboardLanguageHeading.vue`, `DashboardPeriodControl.vue`.
- Server: first paint template (`templates/index.php`, `FirstPaintMeta::titleChip`), `StartPageWidgetSeeds`,
  `ShowWelcomeBannerOnStartPage` (moves only single-cell brand tiles), new repair step `ArrangeStartPageTop`.
- Board: design-system `launchpad/LpTitelWidget` draws More inside the widget.
