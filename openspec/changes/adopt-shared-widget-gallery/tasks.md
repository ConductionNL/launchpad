# Tasks: adopt-shared-widget-gallery

Starts once nextcloud-vue `shared-widget-gallery` is on npm. Each numbered task is one small PR on `development`.

- [ ] 1. Bump `@conduction/nextcloud-vue` to the release with `CnWidgetPicker`; extend `utils/widgetPickerCards.js` with `size`, `unavailable` and `badge` per card, and a `source` that says whether a card is a widget, an app tile, a catalogue app or a custom tile. Jest: the card shape for each source, the role reason, the legacy badge (REQ-WDG-071)
- [ ] 2. Mount `CnWidgetPicker` in `Views.vue` through a small adapter that maps `add`, `drag-start`, `drag-end` and `card-form` onto today's actions; move the assistant line, the tile form and "Can't find your app?" into the slots. Jest: an adapter test that fires every picker event and asserts the launchpad action; keep the catalogue, assistant, tile form and discovered tests, now mounting `CnWidgetPicker` (REQ-WDG-071, REQ-WDG-072)
- [ ] 3. Replace `DropOutline` with `CnWidgetDropOutline` and `WidgetMiniature` with `CnWidgetMiniature`; replace `addAtChoices.js` with the library's `widgetPlacement.js`. Jest: `Views.vue` wiring of the outline's `drop` and `cancel` (REQ-WDG-073)
- [ ] 4. Delete `WidgetPickerModal.vue`, `DropOutline.vue`, `WidgetMiniature.vue`, `addAtChoices.js` and the tests that moved to nextcloud-vue; a source test that none of them is imported (REQ-WDG-071)
- [ ] 5. Run the picker journeys unchanged: `widgets-picker.spec.ts`, `widgets-picker-board-sync.spec.ts`, `widgets-picker-assistant.spec.ts`, `widget-picker-miniatures.spec.ts`, `drag-widget-onto-grid.spec.ts`, `add-widget-modal.spec.ts`, `more-menu-add-widget.spec.ts`; record the run in the PR (REQ-WDG-073)
