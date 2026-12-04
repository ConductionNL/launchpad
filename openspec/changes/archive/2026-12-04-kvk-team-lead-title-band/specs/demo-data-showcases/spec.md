## ADDED Requirements

### Requirement: The team lead's page opens with the greeting band of its board

The kvk-boards seed SHALL open the teamleider dashboard with the title widget: the date, the greeting as the heading,
a sentence counting the team's open cases, the deadlines of this week and the overdue cases, and the four figures.
Card links on that dashboard SHALL sit in the card header.

#### Scenario: The team lead opens Mijn team

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team" in the morning
- **THEN** the page opens with "Goedemorgen, Ruud" as its heading and a sentence starting "Het team heeft"
- **AND** "Werkvoorraad per medewerker" shows "Herverdelen in Dossiq" in its header
