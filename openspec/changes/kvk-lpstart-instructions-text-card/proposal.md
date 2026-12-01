# kvk registratie Werkinstructies as plain text cards

## Why
Board kvk/LpStart draws "Werkinstructies" as white cards with title, grey line, a "nieuw" pill and a chevron, no icon.
Live drew `card-row` (tinted icon square, grey card, bold title): compdiff flagged background, title row and structure
on all four cards.

## What changes
- `data/demo-seed/kvk-boards.json`, registratie "Werkinstructies": `linkLayout: text-card` (nextcloud-vue #2637);
  UBO-opgave 2.3 carries `badge: "nieuw"` instead of "nieuw ·" in its description.
- `lib/widget-text-paths.json`: `links` translates `sections[].links[].badge`; en strings updated.

Needs a nextcloud-vue release containing #2637 and the lock bump; without it the layout falls back to `card`.
