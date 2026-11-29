# Tasks: drag-widget-onto-grid

Spec only. The build is a separate change, after this one merges.

- [x] 1. Drag out (REQ-WDG-051): a card in Add widget is draggable onto the GridStack grid as an external item at the
      widget type's default size; on drag start the window collapses to the tray of board LpWidgetSlepen; the drop
      outline shows the cells and the column/row/size line; drop adds the placement to the draft at that cell; drop
      or Escape restores the window. Verify: Vitest on the tray state and the drop handler (cell, size, draft entry);
      Playwright drags the Calendar card to column 7, row 3 and reads the placement in the draft.
- [x] 2. Add at… (REQ-WDG-052): Enter on a card, or the tray's Add at…, opens the menu with the four choices and the
      computed spots in their labels; Choose column and row places with the arrow keys and Enter, Escape goes back to
      the card. Verify: Vitest on the spot computation (first free, top shifts down, bottom after the last widget);
      Playwright keyboard-only run.
- [x] 3. Set-up after drop: a type with a configuration form opens it after the drop, and Cancel there removes the
      dropped placement from the draft. Verify: Vitest.
- [x] 4. Translations of every string of board LpWidgetSlepen (en, nl, every shipped locale), plus "widgets below
      move down".
- [x] 5. (live 29 Nov cloud b-launchpad on NC 34 + MariaDB: drag-widget-onto-grid.spec.ts 4/4; tray, drop outline and Add at… menu screenshotted against LpWidgetSlepen and matching after the board fixes of the -pixel branch) Live check against board LpWidgetSlepen, then archive and sync the delta into
      `openspec/specs/widgets/spec.md`.

Built by help-launchpad-3 (29 Nov 2026, launchpad#2593): `src/utils/dropSpot.js`, `src/utils/addAtChoices.js`,
`src/components/Workspace/DropOutline.vue`, the tray and Add at… menu in `WidgetPickerModal.vue`, the pending spot in
`Views.vue` and `makeRoom` in the store. Vitest: dropSpot, addAtChoices, DropOutline, WidgetPickerModal.dragAndAddAt,
Views.widgetPicker.methods. Playwright `tests/e2e/drag-widget-onto-grid.spec.ts` 4/4 green live on an NC 34 sandbox
(drag Recent activity to column 7, row 3; First free spot by keyboard; Choose column and row with the arrows; Escape).
Task 5 (pixel pass against LpWidgetSlepen, then archive) is left for a lane with the board.
