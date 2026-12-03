## ADDED Requirements

### Requirement: The kvk registratie "Snel naar" heading uses the kvk petrol token
The kvk-boards seed SHALL set the "Snel naar" section heading's `--cn-widget-section-heading-color` to
`var(--kvk-basis-color-accent-1-color-default, var(--color-primary-element))`.

#### Scenario: Petrol heading
- **GIVEN** the kvk-boards seed
- **THEN** the "Snel naar" heading's colour variable reads the kvk accent-1 token first
