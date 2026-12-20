## ADDED Requirements

### Requirement: REQ-TFW-010 Nothing stands above the today-first hero
A dashboard that holds the today-first hero SHALL NOT be given a title widget by an install, seed or import, and the read
view SHALL leave out a title widget such a dashboard already stores, moving the widgets below it up by its rows.

#### Scenario: A seeded dashboard with a stored title
- GIVEN a dashboard with a title widget at row 0, two rows high, and the today-first hero at row 2
- WHEN the reader opens it
- THEN no title row is drawn and the hero is at row 0

@e2e exclude covered by src/views/__tests__/Views.templateWiring.coverage.spec.js 'leaves a stored title out above the today-first hero, and moves the widgets up' (vitest)

#### Scenario: A template install
- GIVEN the `conduction` template, whose first widget is the today-first hero
- WHEN it is installed
- THEN no title widget is stored

@e2e exclude Needs a seeded instance; pinned by TitlePlacementServiceTest and Views.templateWiring.coverage.spec.js.
