# tabs-widget Delta: add-widgets-into-a-container

**Status**: draft
**Scope**: a widget can be added into the open tab of a Tabs widget in edit mode (issue #3499).

## ADDED Requirements

### Requirement: Add a widget into a tab (REQ-TABS-006)

In edit mode the open tab SHALL offer Add widget here exactly as a Container does (container-widget REQ-CONT-010), within the nesting limit of REQ-TABS-005, titled "Add to: <tab label>", and the chosen widget SHALL be placed in that tab's widgets only.

#### Scenario: Add a tile to one tab
- **GIVEN** Pieter edits a Tabs widget with tabs "Werk" and "Samenwerken", and "Samenwerken" is open and empty
- **WHEN** he chooses Add widget here and adds an App or link tile
- **THEN** the tile shows in "Samenwerken"
- **AND** "Werk" is unchanged
