# Proposal: kvk-team-lead-card-styles

## Why
Board kvk/LpTeamLead does not draw every card the same: "Termijnen in gevaar" has a red top
line, "Team vandaag" and "Agenda" are hairline cards with 8px corners and an 18px title, and the
news heading is 18px. The kvk set draws every widget with the 4px orange line and a 20px title,
so compdiff flags these cards.

## What changes
Seed data only: the teamleider dashboard in `data/demo-seed/kvk-boards.json` sets
`styleConfig.cssVars` on four placements. CnWidgetWrapper (nextcloud-vue #2626) sets them on the
widget; thematiq's kvk set reads them (thematiq #2439). No code change; other dashboards and
sets are untouched.
