# Proposal: kvk-team-lead-band-height

## Why
compdiff kvk 20261203-0813 (launchpad 52b0ed6, thematiq f143ed4), board kvk/LpTeamLead:
- band.h 300 vs 279.6 (FLAG). thematiq 31fd213 (#2690) lowers the kvk band rise from 28 to 11px, so the band becomes
  283px with no text movement; the remaining 3.4px is the title cell's end trim (launchpad #3149, `content.cellEndTrim`).
- The greeting sits at y 132.9 vs 135 (FLAG). The next build also draws the figure numbers at 33.6px lines (tiles
  92.6 high), which grows the centred block by about 2px and lifts the greeting by about 1px more.

## What changes
KVK configuration only (data/demo-seed/kvk-boards.json, teamleider title placement): `cellEndTrim: 3.4` (new) and
`blockOffset: -6` (was -9). No code changes; Zuiddrecht and La Frankendesk do not read this seed.
