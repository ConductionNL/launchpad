# A menu placement can draw its links as rows

## Why
Board LpDepartment (zuiddrecht, `&ds=baarn`) draws the team's menu card ("Wegwijs Vergunningen") as small group captions
over link rows: 34px rows 8px in, the link in ink at 14px and a chevron at the end, on the card's 18px inset. Launchpad's
tree without icons draws the organisation menu of LpWorkspace/LpToday instead: flat links in muted 13px, no chevrons, on
a 14px inset (compdiff: content inset 15 vs 19). The two boards want different things from the same widget.

## What changes
A menu placement option `content.linkRows` (boolean, default absent = today's flat list). When true, the wrapper marks
the placement `launchpad-widget--menu-link-rows` and workspace.css draws the rows. The zuiddrecht seed sets it on the
Permits team's "Permits guide". Nothing else changes.
