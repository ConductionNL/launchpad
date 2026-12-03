## ADDED Requirements

### Requirement: kvk Mijn werk tags draw at the board's weight
The kvk seed's "Mijn werk" object-list placement MUST set `--cn-board-tag-font-weight` to 500 in its
styleConfig.cssVars, so its case-type tags draw at 500 as on board kvk/Dashboard.

#### Scenario: seeded Mijn werk card
- GIVEN the kvk demo seed is installed
- WHEN the "Mijn werk" placement is read
- THEN its styleConfig.cssVars `--cn-board-tag-font-weight` is 500
