# Design

- Reuses the options the KCC page already uses (CnObjectListWidget `rowTitle`, CnDataTable `secondary` template,
  the list's `pager` and `allowCreate`). The English string for the meta line already exists in kvk-boards.en.json.
- The board's "stap 4 van 5" meta needs a step count on the case record; dossiq does not carry it as a field, so the
  deadline line stands in (same decision as kvk-kcc-board-rows).
