# An attention list can centre its rows, and a source can write each record's line

## Why
Board kvk/LpStart draws "Vandaag eerst" as rows with the time or day in a fixed column, centred on a two-line title and
meta line, and the meta line names the record ("HR-2026-0380 · termijn 3 december"). Live, the time sits at the top of
the row (compdiff kvk-LpStart: content.firstRowInsetLeft 21 against 81) and every row repeats the source's title
("Termijn deze week"), because a per-record item takes the source title as its reason. The card's title also sits 11px
further from the first row than on the board (gapBelowTitle 36 against 25).

## What changes
- AttentionWidget `content.rowAlign: "center"` (layout `list` only): the "when" column and the chevron centre on the
  row. Default (left out): top-aligned as today.
- Attention source `recordReason` (widget sources and declared ones): with `itemCards`, each record's reason line is
  this template filled from the record: `{path}` a field (dots for nested fields), `{path|longdate}` a date with the
  month in words. A record that fills no token keeps the source title, as today.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`, "Vandaag eerst": `rowAlign: "center"`, source
  `recordReason: "{identifier} · termijn {deadline|longdate}"` (English via the existing string
  "{identifier} · due {deadline|longdate}"), and `styleConfig.cssVars["--cn-widget-header-gap"] = "11px"` as
  "Mijn werkvoorraad" already sets.

Left out, nothing changes: Zuiddrecht and La Frankendesk set neither option.
