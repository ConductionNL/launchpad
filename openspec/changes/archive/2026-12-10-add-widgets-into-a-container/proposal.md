# Proposal: add-widgets-into-a-container

## Why

Issue #3499: there is no way to put a widget into a Container or into a tab. The Container and Tabs widgets render their children from `content.placements[]` and keep moves and resizes inside them (REQ-CONT-005), but nothing adds a child: `ContainerWidget.vue` has no add control and no empty state, and the REQ-CONT-005 scenario "Add a child widget inside a container" is marked `@e2e exclude never built`. Today a holder can only be filled by a template or by hand-written JSON.

## What changes

- In edit mode an empty Container, and the open tab of a Tabs widget, show an empty state with **Add widget here**. A Container or tab that already holds widgets shows the same action in its header.
- **Add widget here** opens the shared Add widget picker (`CnWidgetPicker`, REQ-WDG-071) scoped to that holder: its title says where the widget goes ("Add to: Werk"), and it does not offer a Container or Tabs when the holder already sits at the nesting limit (REQ-CONT-006).
- The chosen widget goes through the same flow as on the page: a card that needs set-up opens Set up widget, and Cancel there goes back to the picker (#3500). The new child is placed at the first free spot of the holder's 4-column inner grid (`useNestedGridManager.placeNewWidget`) and written into the holder's `content.placements[]` in the edit draft (REQ-EDIT-001). Nothing is stored until Save.
- `WidgetRenderer.vue` passes `editMode` and an `update:content` listener to the holder, so the change reaches the draft.
- A dragged widget is not dropped into its own holder (done in #3823 for #3480).

## What does not change

The stored shape: children stay in `content.placements[]`, with the depth limit of 3 checked on the server (REQ-CONT-006). Moving and resizing inside a holder (REQ-CONT-005) and the outer grid stay as they are.

## Kit

The empty state and the scoped picker belong in nextcloud-vue so buildiq and portaliq containers get them too (WIDGET-KIT.md, shared page editor): `CnContainerWidget` gains an edit-mode empty state that emits `add-child`, and `CnPageEditor` opens `CnWidgetPicker` for that holder. Launchpad's own `ContainerWidget.vue` follows the same contract until it renders through `CnContainerWidget`.

## Impact

- Changed: `src/components/Widgets/Renderers/ContainerWidget.vue`, the Tabs renderer, `src/components/Widgets/WidgetRenderer.vue`, `src/views/Views.vue` (picker scope), `src/composables/useNestedGridManager.js`.
- nextcloud-vue: `CnContainerWidget` (empty state, `add-child`), `CnPageEditor` (scoped picker).
- No PHP, database or API change; the server's depth check (REQ-CONT-006) already covers the new payloads.
