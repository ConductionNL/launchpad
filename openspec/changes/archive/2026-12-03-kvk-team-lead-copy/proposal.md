# Proposal: kvk-team-lead-copy

## Why
compdiff kvk 20261203-0634, board kvk/LpTeamLead (coordinator fixes list): the band figures' second lines, the
Doorlooptijd per zaaktype header note and its footnote differ from the board text.

## What changes
KVK configuration only (data/demo-seed/kvk-boards.json and its English catalogue kvk-boards.en.json). No code.
- Figure notes: "+3 sinds vrijdag", "norm 5, vorige maand 3,9", "2 al over tijd", "3 inschrijvingen".
- Doorlooptijd header note: "werkdagen, afgesloten in november".
- Doorlooptijd footnote: the board's "Gemeten van ontvangst tot bevestiging; ..." sentence.

## Decisions to confirm
- The notes are static board text, not computed from the seed; "november" is fixed board text as well.
