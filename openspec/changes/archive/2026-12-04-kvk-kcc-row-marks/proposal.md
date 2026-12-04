# The kvk KCC page list rows carry the board's coloured mark

## Why
Board kvk/Dashboard draws a 4px bar at the start of every row of "Mijn werk" and "Vragen van het KCC": red when
overdue, orange when due within a week, petrol otherwise. compdiff measures it as the first row's left inset (23 vs 35).

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: `content.rowMark` on both lists, a due rule on the date their due column
reads (`deadline`, `slaDeadline`) with that column's own `variantWhen` (lt 1 error, lte 7 warning). Data only; drawn
by nextcloud-vue#2629 (CnObjectListWidget `content.rowMark`) once launchpad's lock carries that release. Before the
bump the key is ignored.
