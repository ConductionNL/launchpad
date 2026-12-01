# The kvk registratie page draws no discussion box

## Why
compdiff kvk/LpStart (local measure 20261201-1807, launchpad 773118c): an extra "Gesprek" card (1240x72.8 at y 95,
"Could not load this integration.") sits above the greeting band on live. It is launchpad's DashboardDiscussion, shown
on every collaborative dashboard; the registratie page is a group dashboard. The board has no discussion, and the card
pushes the band 73px down (pageHeader titleY flag).

## What changes
- Generic: a demo seed dashboard may carry `conversationEnabled` (true/false), written to the dashboard's existing
  conversation switch (REQ-LEAF-006). Absent: the stored value stays, so every existing seed behaves as before.
- kvk-boards.json, registratie page ("Vandaag"): `conversationEnabled: false`.
