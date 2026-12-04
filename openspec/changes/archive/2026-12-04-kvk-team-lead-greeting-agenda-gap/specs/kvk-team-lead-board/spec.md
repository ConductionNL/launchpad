## MODIFIED Requirements

### Requirement: The kvk team lead greeting and Agenda follow the board

The kvk example set's teamleider title placement SHALL offset its centred block by -3.8px (`blockOffset`), and its
Agenda placement SHALL set `--cn-widget-header-gap` to 10.4px, so the greeting's top is at y 135 and the Agenda's first
row starts 25px under its title.

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the greeting's top is at about y 135 and the figure tiles at about y 229
- **AND** the Agenda's first row starts about 25px under the title
