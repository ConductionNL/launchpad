---
kind: spec
depends_on: []
chain: []
---

# Proposal: user-tour-teaches-the-dashboards

## Why

Ruben's review of 29 November 2026, launchpad item 50: the two-step user tour makes no sense. Step 1 pointed at
More and said the dashboards are there; step 2 asked the person to open Flows. Neither taught what a person does
with dashboards every day. The tour should teach how to switch dashboards, how to star one as a favourite, how to
create one and how to edit one, each step on the real control.

## What changes

In `runtime-shell`, REQ-SHELL-010 (modified):

- The tour `launchpad:getting-started` gets five steps: open More (on the More button, moves on when More opens),
  switch (on the dashboard list), favourite (on the first star), create (on New dashboard) and edit (on Edit in This
  dashboard; choosing it enters edit mode and ends the tour).
- The star, create and edit steps are optional, so a person without that control skips the step.
- While a tour is on screen the More menu stays open on a click outside it and opens with the full dashboard list,
  so the tour's Next does not close it and New dashboard is there.
- The tour version goes from 2 to 3, so a person who finished the old tour sees the new one once.
- The Flows step is dropped. Flows stays under More, Settings.

Copy in the Conduction voice (hydra writing skill), en and nl.

## What does not change

The admin tour (REQ-SHELL-011), the library's tour drawing, and the More menu outside a tour.

## Follow-up

Board `launchpad/LpEersteKeer` draws the old step 1. It needs a redraw to these steps; until then this spec is the
reference for the tour copy (Ruben's review item overrides the old board).
