## ADDED Requirements

### Requirement: The team lead's case title is plain bold text
The kvk teamleider "Termijnen in gevaar" list MUST set `content.rowTitle: "plain"`.

#### Scenario: A case at risk
- GIVEN an open case at risk titled "Deponering jaarrekening 2025"
- WHEN ruud.hofstede opens the start page
- THEN its Zaak cell shows the title bold without an underline, its case number muted under it, and the row opens the case
