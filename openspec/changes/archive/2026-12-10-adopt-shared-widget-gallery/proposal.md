# Proposal: adopt-shared-widget-gallery

## Why

Ruben decided on 7 Dec 2026 that launchpad's Add widget window becomes the shared gallery that portaliq uses too. nextcloud-vue change `shared-widget-gallery` moves it into the library as `CnWidgetPicker`, with `CnWidgetDropOutline` and `CnWidgetMiniature`. Launchpad then mounts the shared component instead of its own copy, so the two apps cannot drift.

## What changes

- `src/modals/WidgetPickerModal.vue` is replaced by `CnWidgetPicker` from `@conduction/nextcloud-vue`. `Views.vue` mounts it.
- Launchpad's stores supply the catalogue: `utils/widgetPickerCards.js` keeps building the cards (Launchpad widgets, Nextcloud widgets, app tiles, the app catalogue, Office) and passes them in as `catalogue`, with launchpad's kinds and sections as props.
- Launchpad's own parts enter through the picker's slots: the assistant line (REQ-WDG-045) in `#before-search`, the App or link tile form (REQ-WDG-040) in `#card-form`, "Can't find your app?" in `#after-sections`.
- `components/Workspace/DropOutline.vue` is replaced by `CnWidgetDropOutline`, and `components/WidgetMiniature.vue` by `CnWidgetMiniature`. `utils/addAtChoices.js` is replaced by the library's `widgetPlacement.js`.
- The placement stays launchpad's: `Views.vue` turns the picker's `add` into `useGridManager.placeNewWidget` in the edit draft (REQ-EDIT-001), as today.

## What does not change

Everything a launchpad user sees and does. REQ-WDG-010, 028, 040, 041, 043, 045, 048, 049, 051 and 052 keep their text and their scenarios. The Playwright journeys that cover them stay as they are and are the acceptance test.

## Impact

- Removed: `src/modals/WidgetPickerModal.vue`, `src/components/Workspace/DropOutline.vue`, `src/components/WidgetMiniature.vue`, `src/utils/addAtChoices.js`, and their tests once the library carries them.
- Changed: `src/views/Views.vue`, `src/utils/widgetPickerCards.js`, `package.json` (the nextcloud-vue version that ships `CnWidgetPicker`).
- No PHP, database or API change.
- Depends on: nextcloud-vue `shared-widget-gallery` released to npm.
