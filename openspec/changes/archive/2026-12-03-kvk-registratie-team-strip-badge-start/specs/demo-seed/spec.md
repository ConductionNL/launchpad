## ADDED Requirements

### Requirement: The kvk registratie team strip starts its initials after the presence line
The kvk-boards seed SHALL configure "Team registratie Utrecht" with `--cn-widget-single-row-title-grow` 0,
`--cn-widget-single-row-body-offset` -6px, `--cn-widget-single-row-padding` 18px 22px and
`--cn-widget-head-note-font-size` 14px.

#### Scenario: Board spacing
- **GIVEN** the kvk-boards seed
- **THEN** the team strip's style variables hold those four values
