# Delta for dashboards

## ADDED Requirements

### Requirement: Edit mode runs on the shared page editor (REQ-EDIT-010)

In edit mode the dashboard's grid MUST be the shared page editor (`CnPageEditor` from `@conduction/nextcloud-vue`,
hydra change `shared-page-editor-kit`), embedded: placing, moving, resizing, the widget menu and undo and redo are the
editor's, while the draft, its Save, the edit lock and the draft bar stay the dashboard's (REQ-EDIT-001..004). Every
change the editor makes MUST land in the draft only, and MUST NOT change a placement field the editor does not edit
(tile content, visibility rules, compulsory flags, translations). Out of edit mode the dashboard MUST render as before.

#### Scenario: A move through the editor is a draft change

- **GIVEN** the owner in edit mode
- **WHEN** they move a widget to another cell
- **THEN** the pill MUST read "Draft · 1 change", no request to store the widget MUST have been sent, and the
  placement's other fields MUST be unchanged

#### Scenario: Undo takes a change back

- **GIVEN** the owner in edit mode who moved one widget
- **WHEN** they choose Undo (or press Ctrl+Z)
- **THEN** the widget MUST be back in its cell and the pill MUST read "No changes"

#### Scenario: Configure keeps launchpad's windows

- **GIVEN** the owner in edit mode
- **WHEN** they choose Configure on a link tile
- **THEN** the tile form MUST open, and on a text widget the widget settings window MUST open
