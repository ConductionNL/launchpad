# Tasks: add-widgets-into-a-container

Fixes #3499. Each numbered task is one small PR on `development` (nextcloud-vue tasks through the coordinator's merge queue).

- [ ] 1. nextcloud-vue: `CnContainerWidget` shows an edit-mode empty state with "Add widget here" and emits `add-child` `{ holderId, tabKey? }`; a filled holder shows the action in its header. Jest: empty state only in edit mode, the event payload (REQ-CONT-010)
- [ ] 2. nextcloud-vue: `CnPageEditor` opens `CnWidgetPicker` for an `add-child`, titled "Add to: <holder>", without Container or Tabs at the nesting limit, and writes the chosen card into the holder's `content.placements[]` at the inner grid's first free spot. Jest: placement, the depth filter, Cancel adds nothing (REQ-CONT-010, REQ-CONT-011)
- [ ] 3. launchpad: `WidgetRenderer.vue` passes `editMode` and `update:content` to Container and Tabs; `ContainerWidget.vue` and the Tabs renderer render the empty state and the header action and emit `addChild`. Vitest (REQ-CONT-010, REQ-TABS-006)
- [ ] 4. launchpad: `Views.vue` opens the Add widget picker scoped to the holder; a chosen card (and Set up widget, with Cancel back to the picker as in #3500) lands in the holder's `content.placements[]` in the edit draft via `useNestedGridManager.placeNewWidget`. Vitest: scope, placement, draft only (REQ-CONT-010, REQ-CONT-011)
- [ ] 5. e2e: un-exclude REQ-CONT-005 "Add a child widget inside a container" and add the tab scenario; run them against a live Nextcloud and record the run in the PR (REQ-CONT-005, REQ-TABS-006)
