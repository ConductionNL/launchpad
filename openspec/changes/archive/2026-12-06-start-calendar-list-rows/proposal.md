# The zuiddrecht Start dashboard draws Calendar today as the board's ruled time list

## Why
Board LpStart (zuiddrecht, measured with `&ds=baarn`) draws "Calendar today" as ruled rows: the time in a 92px
column (14px, 600, ink), 14px gap, title with the place below, and "Open calendar" right of the title. Pieter's Start
dashboard seeds `agendaLayout: "start"`, which the calendar widget does not know, so it falls back to the compact
chips, and the header link sits in the card footer. compdiff zuiddrecht-baarn 20261206-0215 flags the card three times:
`header.actions` 1 vs 0, `content.firstRowInsetLeft` 25 vs 85, `content.minInsetLeft` 25 vs 19.

## What changes
- zuiddrecht seed, Start dashboard, Calendar today: `agendaLayout: "list"` (the existing ruled two-line rows,
  REQ-CAL-022) and `headerLink.placement: "header"` (REQ-WDG-054).
- The dashboard's own customCss sets the list's existing custom properties `--launchpad-agenda-time-width: 92px` and
  `--launchpad-agenda-time-color: var(--color-main-text)`, and the row gap 14px and time 14/600/21 for this dashboard only.

## Impact
Seed data only; no code. Only the zuiddrecht seed's Start dashboard changes.
