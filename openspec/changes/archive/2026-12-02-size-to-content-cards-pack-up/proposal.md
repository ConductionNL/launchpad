# Cards that keep their content's height pack upward

## Why
Board kvk/Dashboard (the KCC page) has 20px between its two rows of cards; live showed 83px. The first-row cards keep
their content's height (`content.sizeToContent`, cards-own-height), but launchpad never passed `float` to
CnDashboardGrid, whose default (`true`) keeps every card on its authored row. The second row stayed on row 8 under an
empty band. The same default kept the grid on whole rows (no row split), so its measuring reached `layout-change`.

## What changes
- Views passes `:float="!packsCardsUp"`. `packsCardsUp` is true in view mode on a dashboard with a placement that sets
  `content.sizeToContent: true`: the grid packs its cards upward (and, being a packing grid with a size-to-content
  cell, measures on split rows, so a card ends within a few pixels of its content).

Default unchanged: a dashboard without a `sizeToContent` card, and every dashboard in edit mode, floats as before.
Only the kvk seed uses `sizeToContent` today; Zuiddrecht and La Frankendesk are untouched.
