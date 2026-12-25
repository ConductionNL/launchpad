## ADDED Requirements

### Requirement: The reader menu follows the board order (REQ-WDG-061)

In view mode a card's action menu ("⋯") MUST list, in this order: the actions the
widget hands to the card's menu (such as an object list's Add with
`content.addPlacement: "menu"`), Refresh, Hide for me where the reader may hide the
widget, one separator, then Documentation, Request a feature and Report a bug.
Refresh MUST be offered on every card that shows the menu and MUST reload that
widget's content. The order follows the WidgetChrome board.

#### Scenario: A task list puts its Add first

- **GIVEN** the Mijn taken widget with `allowCreate: true` and `addPlacement: "menu"`
- **WHEN** the reader opens its ⋯ menu
- **THEN** the first item MUST be "Nieuwe taak", followed by Refresh
- **AND** choosing "Nieuwe taak" MUST open the create form

#### Scenario: Every card offers Refresh and the help items

- **GIVEN** a weather widget on a shared dashboard
- **WHEN** the reader opens its ⋯ menu
- **THEN** it MUST list Refresh, Hide for me, a separator, Documentation, Request a feature and Report a bug, in that order
