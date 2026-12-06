## MODIFIED Requirements

### Requirement: A widget can lie on the page ground

A placement with `styleConfig.surface` `ground` SHALL draw no card frame (no border, no corner radius, no background)
outside edit mode, also in the board look, while keeping its title. In edit mode it SHALL keep the card look.

#### Scenario: Board look

- **GIVEN** the board look and an announcements placement with `surface` `ground`
- **WHEN** the page renders outside edit mode
- **THEN** no hairline box stands around the title and the cards
