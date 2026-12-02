# The kvk KCC page without a discussion box, its ground to the window's sides

## Why
compdiff kvk/Dashboard (local measure 20261202-0756, launchpad 0e38710), 5 high:
- an extra "Gesprek" card (1240x72.8, "Could not load this integration.") above the greeting: launchpad's
  DashboardDiscussion, shown because the KCC page is shared; it also pushes the greeting 88px down (pageHeader titleY);
- page background white on live vs rgb(239,239,239) on the board: the look's background is drawn on the dashboard
  region, which the kvk set narrows to a 1280px column, so the window's sides stay white;
- "Vragen van het KCC" content.gapBelowTitle 27.8 vs 30.8 (no header gap of its own, the set's 8px);
- Agenda content.firstRowInsetLeft 81 vs 23 (separate nextcloud-vue change: an agenda layout with the time in the title).

## What changes
- kvk-boards.json, KCC page: `conversationEnabled: false` (the seed key kvk-lpstart-no-discussion added);
  "Vragen van het KCC" `styleConfig.cssVars["--cn-widget-header-gap"]: "11px"`, as "Mijn werk".
- Generic: a dashboard look with a background colour also exposes it as the CSS variable `--launchpad-look-background`
  on the dashboard region. Nothing reads it in launchpad, so no page changes; a theme set that narrows the column
  (thematiq kvk) uses it to carry the ground to the window's sides.
