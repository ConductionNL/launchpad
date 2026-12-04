# A card can keep its own height, and its head can show its texts as written

## Why
Board kvk/Dashboard draws every card at the height of its content (Mijn werk 361px, Vragen van het KCC 268px, Agenda
333px) while launchpad stretched each card to its authored grid rows (388px). And the board's card "Mail" rendered as
"E-mail": the card head runs the author's title through the app catalogue, where the key "Mail" translates to "E-mail".

## What changes
- `content.sizeToContent: true` on a placement: outside edit mode the page hands the grid `sizeToContent` for that
  item (CnDashboardGrid's existing size-to-content cell), so the card keeps the height of its content. Without it
  nothing changes.
- `content.headerTextAsWritten: true` on a placement: the card head (title, subtitle, header link) shows the texts as
  the author wrote them, without the app catalogue. Without it nothing changes.
- `data/demo-seed/kvk-boards.json`, page `kcc`: every card `sizeToContent`; the Mail card `headerTextAsWritten`; outline
  title icons (briefcase, calendar, newspaper, email) as SVG paths, since the icon registry has no outline keys for them.
