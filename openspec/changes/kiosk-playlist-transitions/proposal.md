---
kind: spec
depends_on: []
chain: []
---

# Proposal: kiosk-playlist-transitions

## Why

Ruben's review of 29 November 2026, launchpad items 55, 56 and 57. The playlist dialog on the Kiosk tab shows each
dashboard by its uuid in a select labelled "Dashboard" under a legend that already says "Dashboards, shown in this
order"; the order can only be changed by removing and re-adding entries; the switch from one dashboard to the next is
a hard cut, or a visible load; and the only time setting is "Check for changes every (seconds)".

Boards are canon. Design-system PR #1231 draws the Kiosk tab (`LpBeheerKiosk`: the switch, the playlists as a table
with their transition and refresh, the screen links as a second table) and the playlist dialog (`LpKioskAfspeellijst`:
the name, the dashboards by name in one ordered list with a drag handle, Up and Down and a keyboard shortcut, seconds
per dashboard, the transition as four radio cards, the page refresh as a select, and the line that the next dashboard
is preloaded).

## What changes

All in `dashboard-kiosk-mode`:

- **REQ-KIOSK-002 (modified)**: a playlist carries `transition` (`instant`, `fade`, `scroll`, `build`; default
  `fade`) next to its ordered entries and `refreshSeconds`; the server validates the enum.
- **REQ-KIOSKUI-001 (modified)**: the playlist dialog as `LpKioskAfspeellijst` draws it.
- **REQ-KIOSK-008 (modified)**: the Kiosk tab as `LpBeheerKiosk` draws it: playlists and screen links as two tables.
- **REQ-KIOSK-010 (added)**: the transitions, including Build (every widget fades out and in on its own, a little
  after the previous one), and `prefers-reduced-motion` forcing Instant.
- **REQ-KIOSK-004 (modified)**: the next entry is fully preloaded, data and widgets, so the switch has no loading
  state; the page refresh interval is the playlist's `refreshSeconds` as set in the dialog.

## Scope

Spec only. The build is a separate change after this one and `admin-sections-one-pattern` merge; the Kiosk tab is
built under this change, not under the per-tab builds of the admin pattern.
