---
kind: spec
depends_on: []
chain: []
---

# Proposal: admin-sections-one-pattern

## Why

Ruben's review of 29 November 2026, launchpad items 52, 53, 58 and 59. The Launchpad administration at
`/settings/admin/launchpad` is not one page but thirteen pages drawn thirteen ways. General uses cards with an h2, a
grey line and a Save per card. Announcements and Roles use h2 headings without cards. Sharing and the other nine tabs
use h3 and h4 headings on the grey background, tables without a frame, and a Save per block that is called "Save
registry" here and "Save start page" there, or that is missing because the block saves at once. Some tabs use
`NcSelect`, others a native select with the label above. Some booleans are switches, others plain check boxes.
Editing an announcement replaces the list with a form inside the tab. Every tab shows the orange buildiq button in
its head.

Boards are canon. The design-system PR #1231 draws every admin tab the same way in the shared admin shell
(board `LpBeheer` over `NcBeheerInstellingen`): `LpBeheerAlgemeen`, `LpAankondiging`, `LpBeheerSjablonen`,
`LpBeheerRollen`, `LpBeheerDelen`, `LpBeheerKiosk`, `LpBeheerAnalyse`, `LpBeheerOnderhoud`, `LpBeheerDemogegevens`,
`LpBeheerGroepsdashboards`, `LpBeheerDetailvelden` and `LpBeheerProfielvelden`. The announcement form is the dialog
`LpAankondigingBewerken`. The Organisation menu tab is gone (change `menu-widget`). The admin head draws no buildiq
button.

## What changes

In `admin-settings`:

- **REQ-ADM-032 (modified)** and **REQ-ADM-036 (modified)**: twelve tabs, in the order of the tab strip of board
  `LpBeheer`: General, Announcements, Templates, Roles and permissions, Sharing, Kiosk, Versions and analytics,
  Controls, Demo data, Group dashboards, Detail fields, Profile fields. Organisation menu is no longer a tab.
- **REQ-ADM-037 (added)**: one pattern for every tab. A tab is a column of settings cards (`CnSettingsSection`), each
  with an h2 title, an optional grey line under it, its rows, and one primary Save at the right of the card it saves.
  Lists are tables with a header row and small buttons in the last column. Selects are `NcSelect`, booleans that
  switch behaviour are `NcCheckboxRadioSwitch` switches, rows of options are radio cards. Dashboards and groups are
  named, never shown by uuid or id. Anything that edits one item opens in the dialog shell, never in the page.
- **REQ-ADM-038 (added)**: no buildiq button on an admin settings page, Launchpad's or any app's.

In `announcements`:

- **REQ-ANN-006 (modified)**: the announcement form is the dialog `LpAankondigingBewerken`, opened from New
  announcement and from Edit on the Announcements tab, with the live preview on its right and the destructive
  actions at the left of its footer. The list never turns into a form.

## Not on the boards

The boards draw the shape, not every setting. A setting a tab has today and its board does not draw keeps its place
in the card that holds that feature, in the same pattern. Nothing is removed by this change except the Organisation
menu tab, which `menu-widget` migrates.

## Scope

Spec only. The build follows in `openspec/changes` per tab once this change and the boards are merged; the kiosk tab
and its playlist dialog are specified in `kiosk-playlist-transitions`.
