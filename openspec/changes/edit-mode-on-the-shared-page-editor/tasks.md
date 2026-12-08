# Tasks: edit-mode-on-the-shared-page-editor

Lane widget-kit-2 (WIDGET-KIT.md, hydra `shared-page-editor-kit` task 2.4).

## 1. Fold

- [x] 1.1 `src/services/editCanvas.js`: from a dashboard and the kit's `change` page, the draft patch (geometry only for
      a move or resize, content and chrome for a configure, removals, additions placed by the host); unknown fields kept.
      vitest, including a round trip over every seeded dashboard (`check:cnpage` data).
      Done: `toEditPage` / `foldEditPage` / `canvasKey` (an id-less seed placement is `widget-<n>`, as `toCnPage` names it).
- [x] 1.2 The draft change count reads the same after a fold as before it (REQ-EDIT-001 counting rules); vitest.

## 2. Edit mode on the kit

- [ ] 2.1 `Views.vue`: in edit mode render `CnPageEditor` `embedded` + `hostAdds` + `hostConfigures` with the widget slot
      as today; the read view stays `CnDashboardGrid`.
- [ ] 2.2 `add` -> launchpad's add flows (tile form, set-up form, Add at, tray drop, Add widget here) and back into the draft.
- [ ] 2.3 `configure` -> `handleContextMenuEdit`; remove -> the existing remove path with `CnRemoveWidgetDialog`.
- [ ] 2.4 Undo and redo on the edit bar (kit), counted as draft changes; vitest.
- [ ] 2.5 Remove what the kit now does: edit-mode drag bookkeeping in `onGridLayoutChange`, duplicate widget-menu code.

## 3. Verify

- [ ] 3.1 Full vitest, eslint, `npm run build`.
- [ ] 3.2 e2e live on NC 34 + PostgreSQL 16: edit-mode-draft, dashboard-edit-bar, remove-widget-asks-first,
      widgets-picker, add-widget-modal, the container flows; selectors moved where the kit's ids differ.
- [ ] 3.3 Board comparison against LpEdit (edit mode with a draft, a widget menu open).
