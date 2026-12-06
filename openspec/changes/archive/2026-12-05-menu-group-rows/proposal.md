# A menu placement can draw its groups as headings over indented links

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) draws the "Intranet menu" card as collapsible groups: a 34px heading
row with a chevron at its start and the label in ink at 15px 600, the group's links under it at 14px in the link
colour, 22px in along a straight 2px rule. Launchpad's tree without icons draws small uppercase captions over a flat
list on a 14px inset instead (compdiff zuiddrecht-baarn 20261205-1811: Intranet menu content inset 15 vs 19, gap
below title 17 vs 20.7, structure differs). LpWorkspace's organisation menu still wants the flat list, so this is an
option.

## What changes
A menu placement option `content.groupRows` (boolean, default absent = today's flat list). When true, the wrapper
marks the placement `launchpad-widget--menu-group-rows` and workspace.css draws the headings, chevrons and rule. The
zuiddrecht seed sets it on both "Intranet menu" placements (LpToday and LpIntranet). Nothing else changes.
