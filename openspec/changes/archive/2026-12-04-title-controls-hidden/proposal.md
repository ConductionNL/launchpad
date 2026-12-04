# A title can hide the page's controls

## Why
Board kvk/LpStart draws the greeting band with the date line, greeting, sentence and figure tiles, and no "Meer"
button. On the live page the More menu docks into the title widget (REQ-TTL-007) and, with the figures under the
text, takes a row or column of its own. compdiff kvk-LpStart 20261202-0756 flags the greeting (titleY 165.6 vs 135)
and the coordinator's fix list asks for no "Meer" in the band.

## What changes
- `content.showControls: false` on a title placement: the page's controls (More, the status line, the period control)
  are not shown on that page. The title keeps its dock, hidden, so the controls do not fall back to the page title row
  or float. With figures under the text the controls column is dropped. Left out (or `true`), nothing changes:
  Zuiddrecht, La Frankendesk and the other kvk dashboards keep today's layout.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: the title sets `figuresBelow: true`,
  `showControls: false` and `dateLineContext: "kantoor Utrecht"` (board date line "maandag 30 november 2026 · kantoor
  Utrecht").
