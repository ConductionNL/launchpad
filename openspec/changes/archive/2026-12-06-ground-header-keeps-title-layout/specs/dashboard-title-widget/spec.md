## ADDED Requirements

### Requirement: A ground header keeps its title layout when it becomes the title widget
When a header placement with `content.ground` true becomes the title placement, its numeric `inlineInset`,
`blockOffset` and `textGap` SHALL be kept in the title's content. A value that is not a number SHALL be dropped.

#### Scenario: The start page title keeps its offset
@e2e exclude the conversion runs server side on read and upgrade; asserted by tests/Unit/Service/TitlePlacementServiceTest.php

- **GIVEN** Pieter's start page whose header has `ground: true`, `blockOffset: -16` and `textGap: 6`
- **WHEN** the header becomes the title widget
- **THEN** the title's content has `blockOffset: -16` and `textGap: 6`

#### Scenario: A non-number is dropped
@e2e exclude asserted by tests/Unit/Service/TitlePlacementServiceTest.php

- **GIVEN** a ground header with `blockOffset: "x"`
- **WHEN** it becomes the title widget
- **THEN** the title's content has no `blockOffset`
