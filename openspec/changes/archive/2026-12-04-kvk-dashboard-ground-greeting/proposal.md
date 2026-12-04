# The kvk KCC page greets on the page ground

## Why
The board kvk/Dashboard opens with a plain heading on the page: the date, then "Goedemorgen, Sanne" as the heading, no
card around it. The seeded KCC page instead drew a 3-row header card titled "Dashboard" with the greeting on a line under it.

## What changes
- `data/demo-seed/kvk-boards.json`, dashboard `kcc`: the header widget uses the existing `ground` look of the header
  widget (`greeting`, `showDate`, `ground`), 2 grid rows high; the widget rows below move up one row.
- Data only: no PHP or JS change. Zuiddrecht and the other seeds are untouched.
