# Proposal: a seeded dashboard carries its own CSS

## Why
Board LpStart draws the start page in a centred 1216 px column, while every launchpad dashboard fills the page. A
dashboard's own CSS (REQ-THM-003, cleaned and scoped to its region) can already narrow one dashboard, but a demo seed
could not set it, so the only way to give a seeded dashboard its board's width was by hand in the look editor.

## What changes
- A seed dashboard MAY carry `customCss`. The seed runs it through the same `CustomCssSanitiser` with the dashboard's
  scope as the look editor does and stores the result; without the key the stored CSS is left alone.
- The zuiddrecht seed adds Pieter's **Start** dashboard (board LpStart, uuid `…00000000000a`): the title with the
  greeting and the date, Today first as one column of three, My work, Calendar today beside Continue where you were,
  From the organisation and All apps. Its `customCss` centres the grid at 1216 px. It is not anyone's default, so
  Pieter's Today and every other demo are unchanged; it opens at `/apps/launchpad/dashboards/8a3e5c10-1f2b-4c3d-9e4f-00000000000a`.

## Not in scope
The four "My work" figure cards of the board (dossiq, pipelinq, decidiq, Tasks counts): no widget draws an app's
count card yet; a later change.
