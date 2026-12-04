# Proposal: kvk-team-lead-figure-notes

## Why
Board kvk/LpTeamLead draws a second line under each band figure: "+3 sinds vrijdag", "norm 5, vorige maand 3,9",
"2 al over tijd", "klok staat stil", "3 inschrijvingen". Live the kvk teamleider band shows "in het hele team",
"norm 5 werkdagen", "inclusief over tijd" and "balie Utrecht". The Doorlooptijd footnote differs from the board too.
Coordinator fix list kvk 20261203-0634.

## What changes
kvk-boards seed only (configuration, no code):
- the four differing `figures[].note` texts take the board's text;
- the Doorlooptijd per zaaktype `footnote` takes the board's text;
- kvk-boards.en.json carries the English text for each.
