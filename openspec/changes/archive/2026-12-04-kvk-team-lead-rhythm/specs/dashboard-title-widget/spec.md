## ADDED Requirements

### Requirement: The title's inline inset is configurable

A title placement with `content.inlineInset` a number from 0 to 64 SHALL inset its text and figures by that many
pixels at the start and end. Without it, or with a value outside that range, the inset SHALL stay 8px.

#### Scenario: Inset set

- **GIVEN** a title placement with `inlineInset` 16
- **WHEN** the page renders
- **THEN** the greeting starts 16px from the placement's left edge

#### Scenario: Default unchanged

- **GIVEN** a title placement without `inlineInset`
- **WHEN** the page renders
- **THEN** the greeting starts 8px from the placement's left edge
