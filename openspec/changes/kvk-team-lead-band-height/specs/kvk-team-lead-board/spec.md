## MODIFIED Requirements

### Requirement: The kvk team lead greeting band follows the board

The kvk example set's teamleider title placement SHALL end its band 3.4px before its grid cell (`cellEndTrim`) and
offset its centred block by -6px (`blockOffset`), so the band measures 279.6px and the greeting sits at y 135.

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the greeting band is about 279.6px high and the greeting's top is at about y 135
