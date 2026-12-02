# The kvk team lead's lead time counts the cases closed in the past month

## Why
"Doorlooptijd per zaaktype" on the kvk team lead page (board kvk/LpTeamLead) read 126,0 werkdagen for Deponering
jaarrekening. dossiq's case-type breakdown averaged every closed case ever, and one case closed 516 days ago had
taken 182 days. The widget's footnote says "afgesloten in de afgelopen maand", and the board shows 1,2 to 6,5.

## What changes
`data/demo-seed/kvk-boards.json` only: the widget's `endpointSource.params` gets `"breakdownClosedWithin": "1m"`.
That is dossiq's generic opt-in window (dossiq#7721, `openspec/changes/lead-time-breakdown-closed-within`). Other
seeds and templates keep the old behaviour.
