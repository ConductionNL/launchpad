# grid-layout delta: view-mode-keeps-the-layout

## ADDED Requirements

### Requirement: Viewing a dashboard stores no layout

Outside edit mode the workspace MUST NOT store a layout the grid reports (size-to-content measuring, packing). Only in edit mode is a reported layout stored.

#### Scenario: A card sized to its content
- GIVEN a shared dashboard with a card that has `content.sizeToContent`
- WHEN its owner or an editor opens the dashboard and the card takes a height other than its stored one
- THEN no placement is written, no dashboard version is added and no draft bar appears

#### Scenario: Edit mode
- GIVEN the dashboard is in edit mode
- WHEN the user moves or resizes a card
- THEN the new layout is stored as before
