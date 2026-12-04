# Proposal: The zuiddrecht seed's maintenance notice reaches the communications team only

## Why
Of the five launchpad boards the zuiddrecht demo is measured against (LpToday, LpStart, LpDepartment, LpManagement1440,
LpIntranet1440), only the intranet board draws the "Case system maintenance on Saturday" notice. The seed sent it to
everyone (`targetGroups: []`), so the notice bar sat above Today, the department page and the start page too, where
the boards draw no notice: one extra component on each (compdiff zuiddrecht-baarn 20261204-1132, the same on
zuiddrecht).

## What changes
- The seed's maintenance notice targets the `communicatie` group: the intranet's owner (Team Communicatie) still sees
  it above the intranet, as board LpIntranet1440 draws; Pieter, Marieke and Hanneke no longer see it above their pages.

## Impact
Seed data only (zuiddrecht-boards). No code change, no schema change; `occ launchpad:demo:load` rewrites the same row
(fixed uuid). The Baarn house style reads the same seed, so both demos move toward the same boards.
