---
kind: spec
depends_on: []
chain: []
---

# Proposal: more-menu-says-why-read-only

## Why

Ruben's review of 29 November 2026, launchpad item 28: when a person opens More on a dashboard they cannot change,
the This dashboard group silently has fewer actions. Nothing says why Edit is missing. The person should read, under
the This dashboard heading, a short notice that says why, with the reasons the permission model knows.

Board `launchpad/LpMeerAlleenLezen` (design-system#1225) draws it: Vandaag as a group dashboard. On the right,
directly under the heading This dashboard and before the actions, a calm notice in the information style (light
primary background, information icon): "This is a group dashboard. Only the group's managers can change it. Make a
copy to create your own version." Below it only the actions that do not change the dashboard: Copy link to this
dashboard, Duplicate as new dashboard and Download. Edit, Add widget, Share, Set as default and Delete are absent.
Settings sits folded at the bottom. The board note gives the text per reason. Boards are canon, so the spec follows
the board.

## What changes

All in `runtime-shell`:

- **REQ-SHELL-021 (added)**: on a dashboard the person cannot change, This dashboard opens with one notice that
  names the reason, then lists only Copy link to this dashboard, Duplicate as new dashboard (under its own rule) and
  Download. The reasons and their texts (en / nl, from the board):
  - shared with view rights only (`permissionLevel` `view_only`): "This dashboard was shared with you to view." /
    "Dit dashboard is met je gedeeld om te bekijken."
  - a dashboard the administrator provides for everyone (source `default`): "Your administrator has pinned this
    dashboard." / "Je beheerder heeft dit dashboard vastgezet."
  - a group dashboard (source `group`): "This is a group dashboard. Only the group's managers can change it. Make a
    copy to create your own version." / "Dit is een groepsdashboard. Alleen de beheerders van de groep kunnen het
    aanpassen. Maak een kopie om je eigen versie te maken."
  - screen view: "This dashboard is in screen view and can only be viewed." / "Dit dashboard staat in schermweergave
    en is alleen te bekijken."

The reasons are read from what the page already knows (`canEdit` per REQ-SHELL-002, the dashboard's `source` and the
share's `permissionLevel`); no new permission state, endpoint or request is introduced. The "pinned by your
administrator" reason maps to the administrator-provided dashboard (source `default`, seeded from an admin template),
because launchpad has no separate lock flag on a dashboard; the co-editing lock (`dashboard-locking`) is a temporary
edit lock, not a reason a dashboard is read-only, and keeps its own notice.

REQ-SHELL-013 (One More menu) is not modified here, because `standard-navigation-on-app-pages` already carries a
MODIFIED copy of it; REQ-SHELL-021 narrows its This dashboard list for the read-only case only. Set as default is
absent on a read-only dashboard per the board, even though it does not change the dashboard itself.

## Out of scope

- Who may edit which dashboard (REQ-SHELL-002, dashboard-sharing, admin-templates): unchanged.
- The screen view draws no More menu (dashboard-kiosk-mode REQ-KIOSK-001, change `kiosk-looks-like-the-dashboard`),
  so the screen-view text has no scenario here; it is specified so the text table matches the board.
- The edit-bar and co-editing lock notices: unchanged.

## Boards

LpMeerAlleenLezen (new), LpMeer (the owner's full menu, reference).
