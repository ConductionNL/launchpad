# The title's text gap is configuration

## Why
Board LpDepartment (zuiddrecht and `&ds=baarn`) draws the department dashboard's name with its kind chip 16px under it
and the name at y 95. The title widget fixes 4px between the title and its line (6px for a greeting heading), so the
chip stood 4.6px under the name and, centred in its two rows, the block stood 22px low (compdiff pageHeader titleY 117.5
vs 95, subtitle gap 4.6 vs 16.3; workspace-demo run 47522122834).

## What changes
The title widget reads `content.textGap` (px, 0 to 48): the space between the title and its line, written as
`--lp-title-text-gap` on the widget root; left out (or out of range) keeps today's 4px / 6px. The zuiddrecht seed's
Permits team title sets `textGap: 16` and the existing `blockOffset: -16`. Generic, opt-in per dashboard; no other
dashboard changes.
