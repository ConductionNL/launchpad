# Widget menus carry each widget's own actions

## Why

On the Vandaag board every widget's ⋯ menu only offers Refresh, Hide for me and the help items. To log hours or add a lead, a reader first has to find the right app. Ruben asked on 29 Dec 2026 that each widget's menu hold that widget's own actions (story ConductionNL/launchpad#5117).

## What changes

- A placement may declare `content.menuActions`: a list of `{ label, icon?, href }` or `{ label, icon?, event, payload? }`. A label is a plain string or a language map.
- The reader menu lists these actions after the widget's relayed actions (`widgetMenuActions`) and before Refresh and Hide for me (REQ-WDG-061's board order).
- A link action opens its link. An event action goes through nextcloud-vue's `resolveWidgetHeaderActions(widget, ctx, 'menuActions')` to the dashboard's dispatch. The wrapper emits it as `menuAction` and as a `launchpad:widget-menu-action` window event that names the placement.
- An action that links into an app the reader does not have is hidden.
- Later in the same story: the label paths declared for every widget type (REQ-WTL-008), the calendar widget's "Vandaag" event, and the Vandaag board's actions in the demo seed and the Conduction template.

## Impact

- `src/components/WidgetWrapper.vue`, the new `src/utils/placementMenuActions.js` and its test.
- No stored data changes. A placement without `content.menuActions` keeps the menu it has today.
