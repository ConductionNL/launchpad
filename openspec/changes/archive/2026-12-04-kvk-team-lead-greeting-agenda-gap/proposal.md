# Proposal: kvk-team-lead-greeting-agenda-gap

## Why
compdiff kvk 20261203-1134 (launchpad fa771d8), board kvk/LpTeamLead:
- The greeting's top is at y 132.8 vs 135 (FLAG); the date line and the figure tiles sit about 2px high too
  (block y 108.8 vs 111, tiles 227.2 vs 229).
- Agenda: 28.6px between the title and the first row vs 25 (FLAG).

## What changes
KVK configuration only (data/demo-seed/kvk-boards.json, teamleider dashboard):
- title placement `blockOffset` -6 -> -3.8, so the centred block moves 2.2px down.
- Agenda placement `--cn-widget-header-gap` 14px -> 10.4px.
No code changes; Zuiddrecht and La Frankendesk do not read this seed.
