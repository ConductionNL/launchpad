## ADDED Requirements

### Requirement: REQ-TTL-010 The title widget can show figures beside the title

A title widget whose `content.figures` holds figures SHALL draw them at its right, read as the header widget reads its
figures; a one-row title and a title without figures SHALL draw none. Editing the title SHALL keep its figures.

#### Scenario: A role start page with figures
- **GIVEN** a title widget with `heading` "greeting" and four figures, three rows high
- **WHEN** the dashboard renders
- **THEN** the greeting is the page's h1 and the four figures stand to its right

#### Scenario: Editing the subline
- **GIVEN** that title widget
- **WHEN** its subline is changed in the edit form
- **THEN** its figures are still stored
