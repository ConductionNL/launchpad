# Design: widget-config-dialog-board

## Where the window lives

`CnAddWidgetModal` (nextcloud-vue) renders the window; launchpad's `Views.vue` opens it with `initialType`,
`preselectedType` and `editingWidget`. The window chrome (kicker, title, sections, footer) is library work so that every
app using the modal gets the board's window; launchpad passes the dashboard name as the kicker and stops relying on the
type select.

## Decisions

- D1. No type select. `preselectedType`/`initialType` become the one way to set the type; when the modal is opened
  without one (no LaunchPad control does today, Views.vue openCustomWidgetModal() is always called with the picked
  type), the library keeps its select as a fallback for other apps, behind a prop launchpad leaves off.
- D2. Title "Set up widget: {type}" where {type} is the type's localised name from the shared registry (launchpad#2463
  localised those names). Same title in edit mode: the board draws no separate edit title.
- D3. One Appearance section. The modal's shared appearance block (Show title, Custom title, background, icon) merges
  into the form's own Opmaak fields; a form that declares a title/colour/border field of its own suppresses the
  shared duplicate (livetile already sets `ownsTitle`, launchpad#2463).
- D4. Two columns from 720 px window width by a CSS grid on the section body; a field marks itself full width
  (text areas, lists, previews).
- D5. Footer Cancel / Save in both modes; the submit payload stays `{type, content}` with only the type's fields.

## Risks

- Other apps that open `CnAddWidgetModal` without a type: D1 keeps the select for them.
- e2e specs that select a type in the modal (`widget-*.spec.ts`) move to picking the type in the widget picker.
