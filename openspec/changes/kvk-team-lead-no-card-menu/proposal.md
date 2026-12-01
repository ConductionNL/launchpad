# Proposal: kvk-team-lead-no-card-menu

## Why
Board kvk/LpTeamLead draws no overflow menu on its cards. Live, four team lead cards carry the
widget "…" menu; its 34px button makes the header row taller and centres the title about 8px
lower than the board (compdiff: title inset top 32 vs 22-24, header actions 1 vs 0).

## What changes
Seed data only: `content.showActions: false` on "Werkvoorraad per medewerker", "Doorlooptijd
per zaaktype", "Termijnen in gevaar" and "Team vandaag", as "Agenda" and the news already have.
