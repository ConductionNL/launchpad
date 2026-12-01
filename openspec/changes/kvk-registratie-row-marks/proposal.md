# The kvk registratie work queue rows carry the board's coloured mark

## Why
Board kvk/LpStart draws "Mijn werkvoorraad" as rows without a column header, each starting with a 4px bar: red when
overdue, orange when due within a week, petrol otherwise. compdiff measures the first row's left inset (23 vs 35) and
the header row.

## What changes
`data/demo-seed/kvk-boards.json`, registratie page: the work queue list gets `content.rowMark` on `deadline` with the
due column's own `variantWhen`, `hideHeader: true` and `showActions: false`, the same keys the kcc page lists use.
Data only; the drawing is nextcloud-vue#2629 (CnObjectListWidget `content.rowMark`). Other demos are untouched.
