# widgets delta

## ADDED Requirements

### Requirement: A placement adds its own actions to its reader menu

A placement MAY declare `content.menuActions`, a list of entries `{ label, icon?, href }` or
`{ label, icon?, event, payload? }`, where `label` is a plain string or a language map. The reader's ⋯ menu
SHALL list these entries in declared order, after the widget's relayed actions (`widgetMenuActions`) and before
Refresh and Hide for me (REQ-WDG-061's board order). Choosing a link entry SHALL open its link. Choosing an event
entry SHALL resolve it through nextcloud-vue's `resolveWidgetHeaderActions(widget, ctx, 'menuActions')` and hand it
to the dashboard's dispatch. An entry without a label, or without both a link and an event, SHALL be left out, and
so SHALL a link into an app that is not installed or not enabled for the reader.

#### Scenario: A placement declares menu actions
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a placement with `content.menuActions: [{ "label": "Uren boeken", "icon": "ClockPlusOutline", "href": "/apps/humaniq/mijn/uren" }]`
- WHEN a reader opens that widget's ⋯ menu
- THEN "Uren boeken" is listed after the widget's own relayed actions and before Refresh and Hide for me, and choosing it opens the link

#### Scenario: An event action is dispatched
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a menu action with `event` instead of `href`
- WHEN the reader chooses it
- THEN it is resolved through `resolveWidgetHeaderActions(widget, ctx, 'menuActions')` and handed to the dashboard's dispatch

#### Scenario: No menu actions, no change
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a placement without `content.menuActions`
- WHEN the reader opens its menu
- THEN the menu is as today (relayed actions, Refresh, Hide for me, Documentatie, Probleem melden)

#### Scenario: Labels follow the reader's language
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a menu action label written as a language map `{ "nl": "Nieuwe lead", "en": "New lead" }`
- WHEN a reader with English as their language opens the menu
- THEN it reads "New lead"

#### Scenario: An action of an app that is not installed is hidden
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a menu action whose link points at an app that is not installed or not enabled for the reader
- WHEN the reader opens the menu
- THEN that action is not shown
