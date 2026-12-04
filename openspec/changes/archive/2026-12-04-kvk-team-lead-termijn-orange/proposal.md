# Proposal: kvk-team-lead-termijn-orange

## Why
compdiff kvk 20261203-0813, board kvk/LpTeamLead, Termijnen in gevaar: the upcoming deadlines ("6 december" and so on)
and their dots are drawn in Nextcloud's warning text colour, rgb 166, 86, 0; the board draws them in KVK orange,
rgb 245, 102, 0.

## What changes
KVK configuration only: the teamleider Termijnen in gevaar placement sets
`--cn-cell-date-warning-color: var(--kvk-basis-color-warning-color-default)` (nextcloud-vue #2720). Inert until
launchpad's lock holds a nextcloud-vue release with #2720.
