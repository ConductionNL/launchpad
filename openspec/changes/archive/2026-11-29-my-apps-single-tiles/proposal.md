---
kind: code
depends_on: []
chain: []
---

# Proposal: my-apps-single-tiles

## Why

Ruben's review of 29 November 2026, launchpad item 24 as he clarified it. Board LpVandaag draws "Mijn apps" and
"Samenwerken" the same way: one row of square tiles, each its own widget. The start page and the starter set seeded
"My apps" as a well with a dynamic app list (layout-widgets-replace-multi-tile D3), so on the start page "My apps"
looks and edits differently from "Working together".

## What changes

- The start page seeds "My apps" as one row of square App or link tiles in app mode (one column wide, two rows high),
  one per enabled default app, at most six, under the "My apps" heading. No well.
- The starter set, when the person's app menu is unknown, seeds single app tiles of the enabled most-used apps instead
  of a well.
- A post-migration repair step unpacks every seeded "My apps" well (a well without a title that lists the viewer's
  apps and leaves LaunchPad out) into single tiles at the well's place: the well's own row becomes the first tile, so
  its id stays; its pinned apps come first; every widget a person added to the well becomes a widget of its own after
  the app tiles. Nothing is deleted. A titled well, such as the "Apps" well of the Mijn werkdag template, is left alone.

## Impact

- `lib/Service/MyAppsTiles.php` (new), `StartPageWidgetSeeds`, `StarterWidgetSeeds`, `DashboardService` seeding,
  `DashboardPlatform` (optional app manager), `lib/Repair/UnpackMyAppsWell.php` (new), `appinfo/info.xml`.
- The well itself and its dynamic app list (container-widget REQ-CONT-009) stay; only the seeds stop using it.
