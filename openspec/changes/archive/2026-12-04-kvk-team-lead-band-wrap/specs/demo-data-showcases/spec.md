## ADDED Requirements

### Requirement: The team lead's greeting band wraps its figures under the text

The kvk-boards seed SHALL configure the teamleider title widget with `figuresWrap: true` and gridHeight 4, and caption
the lead-time figure "werkdagen doorlooptijd".

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the band shows the greeting text with the figure cards on a row under it
- **AND** the lead-time figure is captioned "werkdagen doorlooptijd"
- **AND** the registratie and KCC pages are unchanged
