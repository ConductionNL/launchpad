## MODIFIED Requirements

### Requirement: kvk KCC second-row cards open their body at the board's distance
The kvk `kcc` page's Nieuws van KVK, Mail and Recente bestanden placements MUST set `--cn-widget-header-gap` to 9px,
11px and 11px, so their first marked row sits 30.8px under the card title as on board kvk/Dashboard.

#### Scenario: seeded kcc page
- GIVEN the kvk demo seed is installed
- WHEN the kcc page's placements 5 to 7 are read
- THEN their styleConfig.cssVars `--cn-widget-header-gap` are 9px, 11px and 11px
