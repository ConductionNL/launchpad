# The kvk KCC page lists without a column header, as the board

## Why
Board kvk/Dashboard draws "Mijn werk" and "Vragen van het KCC" as rows (title, meta line, deadline) without column
headers. The kcc seed's object lists drew "Zaak / Termijn" and "Vraag / Terugbellen voor" heads, which also kept
the kvk set's first-row rule off those cards (compdiff `header.separator` 1 vs 0).

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: `content.hideHeader: true` on both object lists. Data only; the library's
CnObjectListWidget already reads it (a visually hidden head stays for screen readers). thematiq#2466 makes the kvk
set draw nothing for that hidden head.
