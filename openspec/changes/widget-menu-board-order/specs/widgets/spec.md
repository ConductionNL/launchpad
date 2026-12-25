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

## MODIFIED Requirements

### Requirement: The widget action menu follows the mode (REQ-WDG-050)

In view mode every card MUST show an action menu ("⋯") for every reader, on any dashboard, listing the items of
REQ-WDG-061. A placement's `showActions: false` MUST NOT hide it. A tile, the title widget (REQ-TTL-003), the
today-first hero (it holds the page's More at its top right) and the export render MUST show no action menu.
"Create embed token" MUST NOT be offered in view mode.

In edit mode every widget, at the top level and inside a well (container) or a tabs widget, MUST have an action menu
with Configure, Duplicate, Create embed token and Remove. Create embed token MUST be offered only to people who may
create embed tokens, MUST open the embed token form of launchpad's admin page with this widget chosen, MUST ask to
save first when the draft has changes (REQ-EDIT-003), and MUST be disabled for a widget the draft added but has not
saved. The view-mode menu follows the WidgetChrome board; there is no board for the edit-mode menu yet (Ruben's
review of 27 Nov 2026, item 21).

#### Scenario: View mode shows no embed action

- **GIVEN** an administrator views a dashboard with a tile, a text widget and a news widget
- **WHEN** they hover over each widget
- **THEN** the tile MUST show no action menu
- **AND** the text widget and the news widget MUST each show an action menu that starts with Refresh
- **AND** no widget MUST offer Create embed token

#### Scenario: Edit mode offers the embed action

- **GIVEN** an administrator in edit mode with no unsaved changes, on a dashboard with a chart and a well holding a tile
- **WHEN** they open the action menu of the chart and then of the tile inside the well
- **THEN** each menu MUST list Configure, Duplicate, Create embed token and Remove
- **AND** choosing Create embed token on the chart MUST open the embed token form with that chart chosen

#### Scenario: A member without embed rights

- **GIVEN** a member who may edit the dashboard but may not create embed tokens
- **WHEN** they open a widget's action menu in edit mode
- **THEN** it MUST list Configure, Duplicate and Remove, and not Create embed token
