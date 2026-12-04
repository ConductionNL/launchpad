# Proposal: kvk-team-lead-header-gap

## Why
Board kvk/LpTeamLead starts each card's first row further under its title than the kvk set's 8px header gap: compdiff
(kvk-demo run 46635459467) measured gapBelowTitle Werkvoorraad 8 vs 19, Team vandaag 11.6 vs 22, Termijnen in gevaar
18 vs 22. Doorlooptijd per zaaktype has the same title row as Werkvoorraad on the board.

## What changes
Seed data only: the teamleider placements set `styleConfig.cssVars['--cn-widget-header-gap']` (thematiq #2474, kvk
set): Werkvoorraad per medewerker 19px, Doorlooptijd per zaaktype 19px, Termijnen in gevaar 12px, Team vandaag 18px.
Agenda waits for its re-measure with the list layout (#2932). Other demos and pages untouched.
