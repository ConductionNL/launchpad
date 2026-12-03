## ADDED Requirements

### Requirement: A placement can size its widget head note
The widget head note SHALL take its font size from `--cn-widget-head-note-font-size`, defaulting to 13px.

#### Scenario: Default
- **GIVEN** a placement that does not set the variable
- **THEN** the head note renders at 13px as before
