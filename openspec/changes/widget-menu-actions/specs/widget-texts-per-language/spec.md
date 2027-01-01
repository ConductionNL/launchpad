# widget-texts-per-language delta

## ADDED Requirements

### Requirement: Menu action labels are reader texts on every widget type with chrome

Every widget type that draws a card with a reader menu SHALL list `menuActions[].label` among its translatable
content paths, in the frontend registry and in `lib/widget-text-paths.json` alike (REQ-WTL-008), so a menu action's
label may be a language map that resolves in the reader's language. A type without chrome (the title widget) SHALL
not list it.

#### Scenario: A menu action label in the reader's language
@e2e tests/e2e/widget-menu-actions.spec.ts
- GIVEN a placement whose `content.menuActions` holds `{ "label": { "nl": "Nieuwe lead", "en": "New lead" }, "href": "/apps/pipelinq/leads?new=1" }`
- WHEN a reader with English as their language opens the widget's menu
- THEN the action reads "New lead"

#### Scenario: Both sides declare the path
@e2e exclude a declaration in two files, not a browser behaviour; covered by src/constants/__tests__/widgetTextPaths.spec.js::every type with chrome lists its menu action labels, on both sides (widget-menu-actions) (vitest), which checks the registry and lib/widget-text-paths.json for the same path
- GIVEN the frontend registry and `lib/widget-text-paths.json`
- WHEN the parity test compares them
- THEN every type with chrome lists `menuActions[].label` on both sides, and the title widget on neither
