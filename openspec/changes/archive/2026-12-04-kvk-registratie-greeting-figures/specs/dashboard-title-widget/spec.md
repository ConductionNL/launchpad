## ADDED Requirements

### Requirement: The title's centred block can be offset vertically

A title placement with `content.blockOffset` a non-zero number from -32 to 32 SHALL move its centred text and figures
that many pixels down (positive) or up (negative) inside the placement. Without it, or with a value outside that range,
the block SHALL stay centred.

#### Scenario: Offset up

- **GIVEN** a title placement with `blockOffset` -12
- **WHEN** the page renders
- **THEN** the greeting is 12px higher than it would be centred, and the placement's size is unchanged

#### Scenario: Default unchanged

- **GIVEN** a title placement without `blockOffset`
- **WHEN** the page renders
- **THEN** the greeting and figures are centred in the placement as before
