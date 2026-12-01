# The attention feed can draw ruled rows with a when column

## Why
Board kvk/LpStart draws "Vandaag eerst" as ruled two-line rows: a 46px when column (a time today, "vandaag", or a day
and short month) in the colour of the item's urgency, the title (15px, medium) with a grey line under it, and a chevron;
the whole row is the link. Launchpad's attention widget only drew bordered lines with an app chip and an action button,
or side-by-side cards (compdiff kvk-LpStart: content inset 81 vs 21).

## What changes
- `content.layout: "rows"` on an attention placement: ruled rows, each a link, without app chip, action button or
  filter field. With `itemCards: true` each row is one record.
- `content.whenField`: the record field shown in the when column (e.g. `deadline`). Empty without it.
- `expandToRecords` keeps the record on its item.
- CSS variables with defaults: `--launchpad-attention-when-width` (46px), `--launchpad-attention-when-color-info|warning|error`
  (`--color-primary-element`, `--color-warning`, `--color-error`), `--launchpad-attention-rule-color`,
  `--launchpad-attention-chevron-color`.
- `data/demo-seed/kvk-boards.json`, group `kvk-registratie`: "Vandaag eerst" uses `layout: rows`, `itemCards: true`,
  `whenField: deadline`; the card header carries the title.

Neutral for every other demo: nothing changes without `layout: rows`.
- Same seed, same page: the Agenda card uses nextcloud-vue's existing `agendaLayout: start` (start time only, 48px
  column; `list` drew the 96px time range, compdiff first row inset 117 vs 81), and the team strip sets
  `showActions: false` (no card menu, as the board).
- Same seed, same page: the Agenda card uses nextcloud-vue's existing `agendaLayout: start` (start time only, 48px
  column; `list` drew the 96px time range, compdiff first row inset 117 vs 81), and the team strip sets
  `showActions: false` (no card menu, as the board).
