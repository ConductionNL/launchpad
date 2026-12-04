# The attention widget can draw ruled rows with a "when" column

## Why
Board kvk/LpStart draws "Vandaag eerst" as ruled rows: a 46px column with when the thing is due (a time today,
"vandaag", or day and month), the title over a grey line of context, and a chevron; the whole row is the link.
Launchpad's attention widget only knows its default rows (coloured edge, app chip, action button) and the columns
layout. compdiff kvk-LpStart: first row inset 21 vs 81.

## What changes
- AttentionWidget `content.layout: "list"`: one link row per item, a "when" column, title and reason, chevron; no app
  chip, no action button, no row filter. `content.whenField` names the record field the "when" reads (per-record
  items, `itemCards: true`); without it, or for a counted item, the column stays empty so the inset holds.
  The column takes the severity colour; `--launchpad-attention-when-width`, `--launchpad-attention-rule-color`,
  `--launchpad-attention-when-color`, `--launchpad-attention-chevron-color` tune it.
- `expandToRecords` keeps the record on each per-record item (`record`).
- kvk-boards seed, registratie page: Vandaag eerst uses `layout: "list"`, `itemCards: true`, `whenField: "deadline"`.

Default unchanged: without `layout: "list"` every widget draws as before (Zuiddrecht, La Frankendesk untouched).
