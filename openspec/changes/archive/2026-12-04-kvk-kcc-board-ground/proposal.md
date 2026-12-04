# The kvk KCC page on the board's grey ground, card bodies at the board's distance

## Why
compdiff kvk/Dashboard as sanne.verhoeven (kvk-demo#24 run 46655509692, launchpad 25015dc), 3 high:
page background rgb(239,239,239) on the board vs white live; content.gapBelowTitle Agenda 24.8 vs 30.8 and
Mijn werk 27.8 vs 30.8.

## What changes
- Generic: a demo seed dashboard may carry `themeBackgroundColor` (`#rrggbb`), written to the dashboard's existing look
  field (REQ-THM-001). Absent: the field is left as it is, so every existing seed behaves as before.
- kvk-boards.json, kcc page: `themeBackgroundColor: "#efefef"`; Mijn werk `--cn-widget-header-gap: 11px`, Agenda
  `14px` (11px since the marked agenda rows of kvk-kcc-agenda-marked, which add their own 3px) in `styleConfig.cssVars` (thematiq kvk.css default 8px), as kvk-lpstart-card-body-gaps did for the
  registratie page.
