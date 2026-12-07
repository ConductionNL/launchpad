# Proposal: kvk-team-lead-agenda-start

## Why
compdiff kvk-LpTeamLead (kvk-demo run 46641089599) flags the team lead's Agenda card: first row inset 117 vs 81 and
gapBelowTitle 18.6 vs 25. Board kvk/LpTeamLead draws the same agenda rows as kvk/LpStart, whose Agenda moved to
nextcloud-vue's `agendaLayout: 'start'` in #2941.

## What changes
Seed data only, teamleider Agenda placement: `agendaLayout` 'list' -> 'start' (as the registratie Agenda) and
`styleConfig.cssVars['--cn-widget-header-gap']` 14px (8px fallback plus the 6.4px shortfall). Other demos and pages untouched.
