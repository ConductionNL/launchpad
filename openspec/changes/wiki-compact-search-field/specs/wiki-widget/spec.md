## ADDED Requirements

### Requirement: The compact layout draws a compact search field (REQ-WIKI-006)
With `content.layout: 'compact'` the `wiki-pages` widget MUST draw its search field as a search input with a magnifier
before the placeholder "Search the wiki" and a label that is visually hidden but read by assistive technology. Typing
in it MUST search the wiki as the default field does. Without the layout option the widget MUST keep the labelled text
field.

#### Scenario: Compact search field
- GIVEN a placement with `layout: 'compact'`
- WHEN the widget loads
- THEN the search field shows a magnifier and the placeholder "Search the wiki"
- AND its label "Search the wiki" is linked to the field and visually hidden
- AND typing "leges" searches the wiki for "leges"

#### Scenario: Default unchanged
- GIVEN a placement without a layout
- WHEN the widget loads
- THEN the search field is the labelled text field
