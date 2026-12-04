# Proposal: kvk-team-lead-agenda-list

## Why
Board kvk/LpTeamLead draws its Agenda card as the same ruled two-line list as kvk/LpStart: a 46px time column in
the primary colour, the title at 15px medium with the location under it, a rule between rows, no day header and no
chip background. Live, the team lead's agenda still draws compact chips under a day header.

## What changes
Seed data only: the teamleider Agenda placement in `data/demo-seed/kvk-boards.json` sets `agendaLayout: list` and
`colorByCalendar: false`, the option #2921 added for the registratie page. No code change; other demos are untouched.
