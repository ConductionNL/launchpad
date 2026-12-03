# Proposal: title-figure-note-size

## Why
compdiff kvk 20261203-1134, board kvk/LpTeamLead: the 3,4 figure tile is 179.8px wide vs 170.3 (FLAG). The board draws
each tile's note line ("norm 5, vorige maand 3,9") at 12px under a 13px caption; the library draws both lines at 13px
(its caption-line size is fixed), so the longest note widens the tile.

## What changes
- Generic: the title widget reads `content.figureNoteSize` (px, 8 to 24). When set, a class on the title and
  `--lp-title-figure-note-size` size the note line of each figure (`.cn-stat-widget__note`); the caption keeps the
  library's size. Left out (every placement today), nothing changes: no class, no variable, no rule applies.
- KVK configuration: the kvk teamleider title placement sets `"figureNoteSize": 12`.
Zuiddrecht and La Frankendesk set nothing and keep today's notes.
