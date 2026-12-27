# No title row above the today-first hero, on every path

## Why
#4355 stopped the read view from injecting a title widget above the today-first hero, but the coordinator's local check
(14 Dec 2026, launchpad main 138c64d8, user noor) still showed "Vandaag", the greeting line and "Meer" above the hero for
the seeded dashboard and for the template install (launchpad cloud feedback, item a). The cause is the server:
`TitlePlacementService::ensure` runs after every install, seed and import and stores a title widget, two rows high, above
the hero. The read view then draws that stored title.

## What changes
- `TitlePlacementService::ensure` gives no title to a dashboard that holds the today-first hero (`opensWithHero`).
- The read view leaves a stored title out when the dashboard holds the hero, and moves the widgets below it up by the
  title's rows, so dashboards installed or seeded before this fix lose the row without a migration. Edit mode still
  shows what is stored.

Synced into the living today-first-widget spec as REQ-TFW-010. Rendered on a seeded instance on 27 Dec 2026: the conduction-boards seed and a `conduction` template install store no title widget, and a title widget put at row 0 above the hero is not drawn.
