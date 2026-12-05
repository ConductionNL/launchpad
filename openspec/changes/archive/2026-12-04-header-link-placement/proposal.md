# A widget's link sits where its placement says

## Why
A placement's `content.headerLink` always rendered at the foot of the card, under a rule. Board kvk/Dashboard (the
Nextcloud dashboard look) draws each card's link in the header, right of the title ("Werkvoorraad", "Pipelinq", "Open
agenda", "Intranet", "Postbus", "Bestanden"). The shared `CnWidgetWrapper` already places a header link in the footer,
in the header or under the title; launchpad pinned it to the footer.

## What changes
- `content.headerLink.placement`: `footer` (default, unchanged), `header` (right of the title) or `title` (under it).
  An unknown or missing value keeps the footer, so every existing page renders as before.
- `data/demo-seed/kvk-boards.json`, page `kcc`: every card's link `placement: "header"`; the news card gets its
  "Intranet" link as on the board.
- No KVK names in code: the option is generic, the kvk story only sets it in its seed.
