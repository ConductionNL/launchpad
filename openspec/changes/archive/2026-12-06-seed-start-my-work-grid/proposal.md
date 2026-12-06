# Seed: Start's "My work" tiles stand as board LpStart draws them

## Why
compdiff (zuiddrecht style=baarn, run 47649125815) and the board crops of LpStart: the board draws the four "My work"
count tiles 292px wide with 16px between them (x 112, 420, 728, 1036) and no rule under the "My work" heading. Live
drew them 286px wide with 24px between them (the Start dashboard's 12px item inset on both sides) and the section
heading's default rule.

## What changes
Only the zuiddrecht demo seed's Start dashboard:
- the "My work" section heading sets `showRule: false` (existing option);
- the custom CSS gives the count tiles (`.cn-kpi-card--board`) an inset that steps 2px per tile with the grid's own
  `--gs-x`: left `12px - x * 2px / 3`, right `6px + x * 2px / 3`, so each tile is 292px with 16px between them and the
  row keeps its outer edges. Other cards keep their 24px gaps.
No code change; every other dashboard and demo is untouched.
