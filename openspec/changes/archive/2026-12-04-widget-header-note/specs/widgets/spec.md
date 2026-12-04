## ADDED Requirements

### Requirement: REQ-WDG-056 A widget's header note shows right of the title

A widget card SHALL show the `note` of the last `header` event its widget emitted in the card header's actions area,
right of the title. An empty note or a payload without a string `note` SHALL clear it. A widget that emits no `header`
event SHALL render as before.

#### Scenario: The people widget reports presence

- **GIVEN** a people placement with `presenceSummary: true` and `presenceSummaryPlacement: 'header'`
- **WHEN** the widget emits `header` with note "9 of 11 present"
- **THEN** "9 of 11 present" shows in the card header right of the title

#### Scenario: The note clears

- **GIVEN** a card showing a header note
- **WHEN** the widget emits `header` with no note
- **THEN** no note shows
