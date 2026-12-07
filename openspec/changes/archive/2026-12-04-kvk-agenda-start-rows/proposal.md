# kvk start pages: Agenda rows as on the boards

## Why
compdiff kvk/LpTeamLead and kvk/LpStart (local measure 20261203-0813): the boards draw the Agenda as rows 64px apart
with a 46px time column, the time 13px medium in petrol, the title 15px medium and the place 2px below it; live rows
are 54px apart with a 14px semibold time in the text colour and a semibold title.

## What changes
Seed configuration only. The teamleider (LpTeamLead) and registratie (LpStart) Agenda placements set nextcloud-vue's
`--cn-calendar-start-*` variables (nextcloud-vue #2723) through `styleConfig.cssVars`. Inert until launchpad's lock
carries a nextcloud-vue release with #2723; no code changes, no other set changes.
