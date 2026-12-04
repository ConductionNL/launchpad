## MODIFIED Requirements

### Requirement: The kvk team lead processing time rows follow the board

The kvk example set's teamleider "Doorlooptijd per zaaktype" placement SHALL set `--cn-chart-bar-list-gap` to 20px,
so its bar rows sit 36px apart.

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the rows of "Doorlooptijd per zaaktype" are about 36px apart
