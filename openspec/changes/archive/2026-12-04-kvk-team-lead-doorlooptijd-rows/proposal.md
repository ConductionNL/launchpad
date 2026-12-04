# Proposal: kvk-team-lead-doorlooptijd-rows

## Why
Board kvk/LpTeamLead draws "Doorlooptijd per zaaktype" with rows 36px apart. The live rows sit 31px apart (compdiff
reports/kvk/20261203-0813, coordinator fix list): the live label line is 16px, not the 21px kvk-team-lead-bar-rows
assumed, so its 15px gap leaves 5px per row short.

## What changes
The kvk example set's Doorlooptijd placement sets `--cn-chart-bar-list-gap` to 20px (16 + 20 = 36). Configuration
only; no code, no other set changes.
