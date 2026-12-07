---
kind: spec
depends_on: []
chain: []
---

# Proposal: clock-caption

## Why

REVIEW-LAUNCHPAD item 67. LpDemoKcc draws its clock without a card title row: a caption line inside the card ("Nu ·
Europe/Amsterdam" beside a clock glyph), the time at 32px as HH:MM and the date under it, all from the top left. The
clock widget could only show its name as the card title and always showed seconds, so the card measured a title row
and a wider time the board does not draw.

## What changes

In `clock-weather-widgets`:

- **REQ-CLOCK-004 (added)**: a digital clock can carry a caption inside the card (`caption`, shown with its timezone)
  and hide its seconds (`showSeconds: false`). Both are kept only when they differ from the default, so a plain digital
  clock persists the REQ-CLOCK-002 shape. The clock form offers both.

The zuiddrecht-kcc showcase sets them on its clock (no title row, caption "Nu", no seconds) and runs its band as the
nextcloud-vue gradient band (`content.gradient`, nextcloud-vue 2.270).
