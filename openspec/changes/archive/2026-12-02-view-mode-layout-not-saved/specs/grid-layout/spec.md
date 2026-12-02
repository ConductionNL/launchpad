## ADDED Requirements

### Requirement: A layout the grid reports outside edit mode is not saved
Launchpad MUST NOT save a layout the grid reports while the dashboard is not in edit mode, and MUST NOT show a
save error for it. In edit mode a reported layout MUST be handled as before.

#### Scenario: a viewer opens a page with cards sized to their content
- GIVEN a group dashboard the user may only view, with cards that keep their content's height
- WHEN the page loads and the grid reports the measured layout
- THEN no layout is sent to the server
- AND no "The layout could not be saved." message shows

#### Scenario: a user moves a card while editing
- GIVEN the dashboard in edit mode
- WHEN the grid reports the moved layout
- THEN it is handled as before
