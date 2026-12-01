# Proposal: kvk-lpstart-card-body-gaps

## Why
compdiff kvk-LpStart (kvk-demo#9, launchpad 68e970e): content.gapBelowTitle Agenda 20 vs 25 and Mijn werkvoorraad 22 vs 25.

## What changes
Seed data only: those two registratie placements set `--cn-widget-header-gap` (thematiq kvk.css, default 8px) to 13px and 11px in `styleConfig.cssVars`. No code; other placements and demos unchanged.
