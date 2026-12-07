# Design: adopt-shared-widget-gallery

## D1. A thin adapter in Views.vue

`Views.vue` keeps the picker's state it has today (`mountedModals.widgetPicker`, `widgetDrag`, `pickerTray`) and maps events:

| Today (`WidgetPickerModal`) | Shared (`CnWidgetPicker`) |
|---|---|
| `add`, `addApp`, `addCatalogueApp`, `addCustom` | `add` `{card, spot}`; the card's `source` field (set by `widgetPickerCards.js`) says which of the four it was |
| `dragCard`, `dragEnd`, `chooseSpot` | `drag-start` (with `keyboard` for Choose column and row…), `drag-end` |
| `tileForm`, `tileSave`, `addApps`, `importBookmarks` | `card-form` plus launchpad's `TileEditor` in the `#card-form` slot, which emits those as before |
| `trayOpen`, `spot` | handled inside the picker; `Views.vue` listens to `drag-end` |

The adapter is the only launchpad code between the picker and the grid manager. It has its own unit test.

## D2. The cards stay launchpad's

`widgetPickerCards.js` already builds cards with a key, a title, a line, a kind, a section, an icon and a miniature. It gains the two fields the shared card needs: `size` (from `cardSize`) and `unavailable` (from the role check, reason "Not allowed for your role"). The "Older widget type" label becomes the card's `badge`. Placing stays launchpad's own behaviour, which the shared picker now requires of every host (REQ-SWG-004): a click selects, Add widget or a double click places at the first free spot, a drag places at the drop.

## D3. Tests move with the code

The picker tests that exercise only browsing, choosing, dragging and Add at… move to nextcloud-vue with the component (nextcloud-vue tasks 2 and 4). The tests that exercise launchpad's catalogue, assistant, tile form and discovered apps stay here and mount `CnWidgetPicker` with launchpad's cards and slots.

## Risks

- **Event mapping gaps.** A launchpad event with no shared counterpart would silently do nothing. Mitigation: the adapter test fires every shared event and asserts the launchpad action it causes, and the e2e journeys in tasks run unchanged.
- **Timing of the tray.** Launchpad collapses to the tray on the tick after `dragstart`, so the browser keeps the drag. The shared picker must keep that timing; `drag-widget-onto-grid.spec.ts` is the check.

## Decisions (Ruben, 7 Dec 2026)

No question was open for this change. Ruben chose launchpad's click behaviour for both apps (Q5), so launchpad's behaviour is unchanged and portaliq follows it. The full list is in portaliq's `pages-on-shared-widget-gallery/design.md`.
