# Design

## Decisions
- 48 columns: the smallest count that holds both 6:5:5 and 2:1. At 1440 with the kvk set's 1280px column and 20px
  gaps a column is 25.75px, so the first row draws 443.5 / 366.25 / 366.25 (board 441 / 367.5 / 367.5).
- Below a 1400px window launchpad's breakpoints fold the grid to 12 columns by ratio (18/15/15 becomes 5/4/4 with
  rounding); GridStack moves a colliding card down. The boards are drawn at 1440; narrower windows were not measured.
