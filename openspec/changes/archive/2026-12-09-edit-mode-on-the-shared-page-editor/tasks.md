# Tasks: edit-mode-on-the-shared-page-editor

Lane widget-kit-2 (WIDGET-KIT.md, hydra `shared-page-editor-kit` task 2.4).

## 1. Fold

- [x] 1.1 `src/services/editCanvas.js`: from a dashboard and the kit's `change` page, the draft patch (geometry only for
      a move or resize, content and chrome for a configure, removals, additions placed by the host); unknown fields kept.
      vitest, including a round trip over every seeded dashboard (`check:cnpage` data).
      Done: `toEditPage` / `foldEditPage` / `canvasKey` (an id-less seed placement is `widget-<n>`, as `toCnPage` names it).
- [x] 1.2 The draft change count reads the same after a fold as before it (REQ-EDIT-001 counting rules); vitest.

## 2. Edit mode on the kit

- [x] 2.1 `Views.vue`: in edit mode render `CnPageEditor` `embedded` + `hostAdds` + `hostConfigures` with the widget slot
      as today; the read view stays `CnDashboardGrid`.
      Done: one `<component>` (read: `CnDashboardGrid`, edit: `CnPageEditor` embedded + `hostAdds` + `hostHistory`,
      `bar` and `widgetMenu` off, launchpad's look through `gridProps`, `canRemove` = `isRemovablePlacement`); the
      slot maps the editor's cnPage widget back to its placement (`placementOf`). Kit gap filled in nextcloud-vue#3361
      (`bar`, `widgetMenu`, `hostHistory`, `history`, `openPicker`, Ctrl+Z), on #3358 (`gridProps`, `canRemove`).
- [x] 2.2 `add` -> launchpad's add flows (tile form, set-up form, Add at, tray drop, Add widget here) and back into the draft.
- [x] 2.3 `configure` -> `handleContextMenuEdit`; remove -> the existing remove path with `CnRemoveWidgetDialog`.
      Done by keeping launchpad's own bar (Add widget opens its picker) and widget menu (Configure, Move, Who sees,
      read confirmation, embed, Duplicate, Remove); their results land in the store draft and come back to the editor
      as an undoable page (`hostHistory`). The kit's `add` / `configure` events are not reached.
- [x] 2.4 Undo and redo on the edit bar (kit), counted as draft changes; vitest.
      Done: launchpad's `CnPageEditBar` `undoable` with the editor's `history`; Ctrl+Z / Ctrl+Shift+Z in the editor.
      `Views.editCanvas.kit.spec.js` runs the real kit editor against the draft fold (move, undo, a host remove undone).
- [x] 2.5 Remove what the kit now does: edit-mode drag bookkeeping in `onGridLayoutChange`, duplicate widget-menu code.
      Done (widget-kit-3, 8 Dec): `onGridLayoutChange` deleted; the read view binds no grid listener (its grid cannot
      be dragged, so nothing it reports is saved: view-mode-layout-not-saved holds by construction), edit mode writes
      through `change` / `history` only. No duplicate menu code: the kit's `widgetMenu` is off and launchpad's own menu
      is the only one. vitest src/views 56 files / 438 green, eslint, build green. Edit flows were green live in the
      3.2 run (edit-mode-draft 5/5, containers/tabs/remove 19/19).

## 3. Verify

- [x] 3.1 Full vitest, eslint, `npm run build`.
      Done (widget-kit-3, 8 Dec): on #3917 with nextcloud-vue 2.312.0-dev.82, vitest 570 files / 5318 tests green,
      eslint clean on the changed files, `npm run build` green; merged as 7012919c.
- [x] 3.2 e2e live on NC 34 + PostgreSQL 16: edit-mode-draft, dashboard-edit-bar, remove-widget-asks-first,
      widgets-picker, add-widget-modal, the container flows; selectors moved where the kit's ids differ.
      Run (widget-kit-3, 8 Dec 22:00Z, sandbox NC34 + sqlite, OR main, php -S; not PostgreSQL): edit-mode-draft 5/5
      after launchpad#3927 (a column change counted every converted widget, 'Draft · 4 changes'); remove-widget-asks-first,
      container-widget, container-tile-sorting, tabs-widget 19/19; dashboard-edit-bar 4/5, the 1440 px one-row check
      green with nextcloud-vue#3392 (waits @dev + bump); widgets-picker / add-widget-modal REQ-WDG-010 edit flows green
      after launchpad#3926; 2 picker-card clicks ('another type...', Announcements) time out in the picker (lane PG's
      area). Open: #3392 in @dev, the picker reds, a PostgreSQL run.
      PostgreSQL run (widget-kit-3, 9 Dec 01:50Z, sandbox NC 34.0.6 + PostgreSQL 16.14, OR main, launchpad development
      94515f38 on nextcloud-vue 2.312.0-dev.86, php -S): edit-mode-draft, dashboard-edit-bar (incl. the 1440 px one-row
      check), remove-widget-asks-first, container-widget, container-tile-sorting, container-add-child, tabs-widget 32/32;
      add-widget-modal close discipline, edit stale-state and REQ-WDG-010 windows 6/6; widgets-picker REQ-WDG-010 add/edit
      modal 3/3, REQ-WDG-011 style editor, -012 validation, -013 close discipline 7/7. The picker-card reds moved to 3.4.
- [x] 3.3 Board comparison against LpEdit (edit mode with a draft, a widget menu open).
      Pass (widget-kit-3, 8 Dec 22:55Z, sandbox NC34 at 1440x900, board rendered from design-system main): the widget
      menu drew Delete in line with the rest; the board sets Remove apart below a line in the error colour: fixed in
      `WidgetEditMenu.vue` (separator + error colour, vitest). Matches: draft pill, columns 6/8/12, Add widget, Dashboard
      settings, Cancel, Save, drag handles and menus on every widget, grid on the page ground. Kept on purpose: undo/redo
      (task 2.4) and the extra menu items (Move, Who sees, Read confirmation: launchpad features the board predates).
      Open: the bar still wraps its More button to a second row at 1440 px until nextcloud-vue#3392 (merged) is in
      `@dev` and launchpad bumps; then tick.
      Ticked (widget-kit-3, 9 Dec): launchpad on nextcloud-vue 2.312.0-dev.86 (has #3392, CnPageEditBar one row; the
      1440 px one-row check was green live with it on 8 Dec); vitest src/views + src/components 298 files / 2702 green,
      build green.
- [x] 3.4 The picker's own specs on the kit picker (lane PG, picker adoption): add-widget-modal 'add-widget picker layout'
      4 tests wait for `.widget-picker__widget` (the old picker's cards), widgets-picker 'another type means cancelling'
      and 'the widget picker' block time out clicking a card. Red on sqlite (8 Dec) and PostgreSQL (9 Dec) alike; not the
      edit canvas. NOTE for PG in COORDINATOR-QUEUE.md (8 Dec 22:14Z).
      Lane PG closed 8 Dec; taken by widget-kit-3 (9 Dec, sandbox NC34 sqlite, launchpad development 9821297e on
      nextcloud-vue 2.312.0-dev.86): add-widget picker layout 4/4 green on the kit's classes (the hover-for-full-description
      test now asserts that no card description is clipped: the kit shows it whole); widgets-picker 'another type' green
      (Cancel brings Add widget back since #3500, so the next type is picked there) and the 'one Add widget entry' test.
      widgets-picker then 15/15: the apps section leaves out the two older-type widgets (no item API versions) while the
      legacy widget bridge is off, its default (#3781), so the spec counts the offered widgets. Still on old ids/classes:
      drag-widget-onto-grid, news-widget,
      widget-picker-miniatures and widgets-picker-board-sync still name the old card ids/classes.
      Done (widget-kit-3, 9 Dec, sandbox NC34 sqlite, launchpad development on nextcloud-vue 2.312.0-dev.89):
      widgets-picker-board-sync 4/4 (cards and scroll body are the kit's `.cn-widget-picker__card` and
      `__body`; the App or link tile card opens its form when chosen, no Add widget click); drag-widget-onto-grid 4/4
      (the tray is found by its role and name, since launchpad's `data-testid="widget-picker-dialog"` on the picker
      falls through onto the tray's root; the dragged card is named in the tray; Add at's `role="menu"` is its list);
      news-widget 10/10 (the edit goes through the Widget settings window, which checks the form on Save and shows the
      reason, so a refused feed URL keeps it open; the layout switch is counted on the edit canvas, which loads the
      items once itself). With add-widget-modal, widgets-picker, container-add-child and widget-picker-miniatures:
      30 passed; the third miniatures test still waits for a 'communities' card this instance does not offer.
      vitest src/views + src/components + src/modals 329 files / 3029 green.
