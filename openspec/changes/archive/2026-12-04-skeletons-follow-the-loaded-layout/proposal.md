# Proposal: skeletons-follow-the-loaded-layout

## Why

Ruben's review of the KVK movie (3 December 2026, item 1): loading states must follow the loaded layout. Vandaag waited
in generic rows (an icon square and two bars) in 'Vandaag eerst', 'Mijn werkvoorraad' and 'Agenda', while the loaded
lists lead with a date column, a coloured left bar and a time column; the greeting figures spun in empty white boxes;
'Vandaag eerst' then said 'Checking your apps…' in a line of text.

## What changes

- A placement's content can choose its placeholder (`first-paint-kinds.json` `byContent`), after the placement's own
  declaration and before its type's: `attention` in `layout: "list"` waits in `dated` rows, an `object-list` with a
  `rowMark` in `marked` rows, a `calendar` in `timed` rows (a block in month or week view). The server's first paint
  (`FirstPaintShell::kindOf`) and the card (`placementPlaceholder`) read the same rules; the shared fixture holds both.
- The server prints the markup of nextcloud-vue's row variants `dated`, `marked` and `timed`
  (nextcloud-vue #2763/#2765); the inline style block's budget moves from 7.75 KB to 8 KB for their rules (8151 B).
- `AttentionWidget` waits in the same placeholder while it asks the apps (the words stay for assistive technology).
- The figures and the object list follow from nextcloud-vue #2767 (CnStatWidget bones, CnDataTable
  `loadingPlaceholder`), taken through `@conduction/nextcloud-vue@dev`.
