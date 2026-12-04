## ADDED Requirements

### Requirement: A placement can set the height of the announcement cards' image band

An announcements placement shown as cards SHALL draw each card's image band at `--cn-announcements-card-media-height`
when the placement's `styleConfig.cssVars` sets it, and at 150px otherwise.

#### Scenario: Height set

- **GIVEN** an announcements placement with `display: 'cards'` and `--cn-announcements-card-media-height: 174px`
- **WHEN** the page renders
- **THEN** each card's image band is 174px high

#### Scenario: Default unchanged

- **GIVEN** an announcements placement with `display: 'cards'` and no such variable
- **WHEN** the page renders
- **THEN** each card's image band is 150px high, as before
