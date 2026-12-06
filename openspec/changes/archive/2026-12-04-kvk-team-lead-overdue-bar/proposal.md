# Proposal: kvk-team-lead-overdue-bar

## Why
Coordinator fix list kvk 20261202-2158, board kvk/LpTeamLead "Werkvoorraad per medewerker": a person with overdue
cases draws the bar in KVK red #bc3f38 (rgb 188, 63, 56); live draws the theme error colour rgb 215, 13, 13.

## What changes
Configuration only: the teamleider Werkvoorraad placement sets the existing nextcloud-vue variable
`--cn-chart-bar-flag-color: var(--kvk-basis-color-negative-bg-default, var(--color-error))` (thematiq kvk token,
#bc3f38). No code change; other pages and demos are untouched.
