# Proposal: edit-mode-on-the-shared-page-editor

## Why

Ruben, 7 Dec 2026: "all widget builders (launchpad, buildiq and portaliq) should reuse the same modals and the same way of building a page." The hydra change `shared-page-editor-kit` (task 2.4) puts launchpad's edit mode on the kit's `CnPageEditor`. The picker, the settings window, the remove dialog and the edit bar are already the kit's (launchpad#3767, #3780, #3843, #3902) and every stored dashboard reads as `cnPage` v1 and writes back unchanged (`npm run check:cnpage`, launchpad#3839). What is left is the grid in edit mode: `Views.vue` still drives `CnDashboardGrid` itself, with its own draft bookkeeping, change count, widget menu and move panel, about 4,000 lines of which a large part only exists because launchpad built the editor before the kit had one.

buildiq already runs its page canvas on `CnPageEditor` in `embedded` mode (buildiq#2293, #2296): the host keeps saving, the kit does placing, moving, resizing, the widget menu and undo. Launchpad adopts the same mode, so a dashboard and a buildiq page are edited by the same component.

## What changes

- In edit mode the grid is `CnPageEditor` `embedded` over the dashboard as `cnPage` v1 (`toCnPage(dashboard, 'launchpad')`). Each `change` the kit emits is folded back into launchpad's draft (`fromCnPage(..., 'launchpad')`): a move or resize writes only geometry, a configure only content and chrome, a remove takes the placement out. Fields the kit does not know (tile content, visibility rules, compulsory flags, `hiddenForViewers`, translations) pass through untouched.
- Undo and redo come from the kit (Ctrl+Z, Ctrl+Shift+Z and the bar's buttons): new for launchpad.
- `hostAdds`: Add widget, a drop from the picker's tray and Add widget here in a container still open launchpad's own flows (the tile form, the set-up form, Add at), and the result is placed through the kit.
- `hostConfigures`: Configure opens launchpad's settings path (`handleContextMenuEdit`: tile form for tiles, `CnWidgetSettingsModal` for the rest), so compulsory widgets, tiles and group tiles keep their rules.
- The widget slot still renders `TileWidget` / `WidgetRenderer` with the dimming, the hidden-for-viewers badge and the right-click menu.
- Out of edit mode nothing changes: the read view stays `CnDashboardGrid`.

## What stays launchpad's

The draft itself and its Save (REQ-EDIT-001..004: one request, the change count on the bar), the edit lock and co-editing presence (dashboard-co-editing), the draft and publication bar (DraftBar, REQ-PUB-007), the Move panel for keyboard and screen-reader moves until the kit's keyboard move covers its board (LpMoveWidget), and the column choice with its responsive `columnOpts`.

## Impact

- Changed: `src/views/Views.vue` (edit-mode grid, draft fold), a new `src/services/editCanvas.js` (cnPage change -> draft patch, as buildiq's `placementCanvas.js`), their vitest specs.
- Deleted once the kit carries them: launchpad's own draft change counting where the kit counts the same, the drag bookkeeping in `onGridLayoutChange` for edit mode.
- nextcloud-vue: none expected; a gap found while building goes into the kit first (MERGE PLEASE queue) and is noted in tasks.md.
- e2e: about 30 specs drive edit mode (edit-mode-draft, dashboard-edit-bar, widgets-picker*, remove-widget-asks-first, container flows); their selectors are checked against the kit's test ids and each runs live before the change is archived.
- No PHP, database or API change: Save sends the same payload.
