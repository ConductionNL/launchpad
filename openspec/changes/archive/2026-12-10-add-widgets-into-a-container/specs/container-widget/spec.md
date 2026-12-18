# container-widget Delta: add-widgets-into-a-container

**Status**: draft
**Scope**: a widget can be added into a Container in edit mode (issue #3499).

## ADDED Requirements

### Requirement: REQ-CONT-010 Add widget here

In edit mode a Container SHALL offer **Add widget here**: as an empty state when it holds no widget, and as an action in its header when it does. The action SHALL open the shared Add widget picker (REQ-WDG-071) scoped to that Container, titled "Add to: <container title>" (or "Add to: Container" without a title). The chosen widget SHALL go through the same set-up flow as a widget added to the page, and SHALL be placed at the first free spot of the Container's inner grid (REQ-CONT-002) in the edit draft (REQ-EDIT-001). Nothing SHALL be stored until Save, and Cancel SHALL add nothing. Outside edit mode an empty Container SHALL show neither the empty state nor the action.

#### Scenario: Fill an empty container
- **GIVEN** Pieter edits My workspace, which has an empty Container titled "Werk"
- **WHEN** he chooses Add widget here in it and adds a Label widget
- **THEN** the Container shows the Label at column 1, row 1 of its inner grid
- **AND** no other widget on the page moves
- **AND** after Save the Container's `content.placements[]` holds the Label

#### Scenario: Cancel adds nothing
- **GIVEN** Pieter has opened Add widget here on the "Werk" Container
- **WHEN** he chooses Cancel in the picker
- **THEN** the Container is unchanged and the draft has no change

#### Scenario: No action outside edit mode
- **GIVEN** My workspace has an empty Container and is not in edit mode
- **THEN** the Container shows no Add widget here

### Requirement: REQ-CONT-011 The picker respects the nesting limit

The picker opened by Add widget here SHALL NOT offer a Container or Tabs when the holder already sits at the nesting limit of REQ-CONT-006, so a child that the server would refuse cannot be chosen.

#### Scenario: A third-level container offers no container
- **GIVEN** a Container inside a Container inside a Container
- **WHEN** Pieter chooses Add widget here in the innermost one
- **THEN** the picker shows no Container and no Tabs card
