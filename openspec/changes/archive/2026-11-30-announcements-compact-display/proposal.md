---
kind: spec
depends_on: []
chain: []
---

# Proposal: announcements-compact-display

## Why

REVIEW-LAUNCHPAD item 67. Coordinator decision of 30 November 2026 (~10:00 CET, from the showcase-intranet report):
LpIntranet's "Nieuws" card is a compact list (title, then "zuiddrecht.nl · vandaag", rows under a rule), and that list
wins over REQ-ANN-010's full cards. design-system#1270 redrew LpIntranet and LpDemoGemeenteDuin with "Nieuws" as the
compact display option of the Announcements widget. Live, the widget always drew the full cards with the category
filter, the read row and Open, so the card could never pair with the board.

## What changes

In `announcements`:

- **REQ-ANN-010 (modified)**: the widget has a display option. `full` (the default) is today's widget. `compact` shows
  each announcement as one row: its title, and under it its category and the day it was published ("zuiddrecht.nl ·
  vandaag"), rows divided by a rule. A row opens the announcement's view (REQ-ANN-011). The compact list has no category
  filter, no read row and no Manage button; the read confirmation stays in the view.

Demo data: the LpIntranet and Gemeente Duin "Nieuws" placements use the compact display on the zuiddrecht.nl category,
and the seed carries a fourth zuiddrecht.nl item and the publication days the boards draw.
