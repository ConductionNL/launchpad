---
kind: spec
depends_on: []
chain: []
---

# Proposal: live-tile-caption

## Why

REVIEW-LAUNCHPAD item 67. LpDemoKcc draws its two live tiles without a card title row: the title with a green "live"
mark on one line, the value at 28px with its unit smaller beside it, and the source line "kcc-api.zuiddrecht.nl · elke
60 s" under it. The live tile could only show its name as the card title and the value as one string, so compdiff
measured a title row the board does not draw.

## What changes

In `live-data-tile-widget`:

- **REQ-LIVETILE-021 (added)**: `content.caption: true` draws that caption look. Kept only when on, so a tile saved
  without it persists as it was. The Live data form offers it.

The zuiddrecht-kcc showcase sets it on both live tiles and hides their card title row.
