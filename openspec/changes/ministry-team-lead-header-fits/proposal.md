# Proposal: ministry-team-lead-header-fits

## Why
Live on a voorbeeldzaken stack with dossiq data (live-launchpad-2, 4 Dec 2026), Hans Koster's "Mijn team"
header did not fit its cell: once the summary sentence has its counts, the figure tiles wrap under it, the
content is 200 px in a 3-row (188 px) cell, so the date line sits above the cell and the tiles run 12 px past
its bottom. Board rijkshuisstijl/LpTeamLead draws the date line, the greeting, the summary and the figure
tiles below the summary, as Wouter's LpToday header already does in 4 rows with `figuresBelow`.

The "at risk" figure values and the over-norm bars fall back to `var(--color-error)` when the rijkshuisstijl
token set is not applied. On Nextcloud 32 and later that token is the light error background (#FFE7E7), so the
number reads as near-white on white. Nextcloud's error text and element tokens are the right fallbacks.

## What changes
Seed data only (voorbeeldzaken-boards): Hans's title widget takes 4 rows with `figuresBelow: true`, the
widgets under it move down one row, and the three negative colours fall back to `--color-text-error` (text)
and `--color-element-error` (bar fill), each with `--color-error-text` behind it.
