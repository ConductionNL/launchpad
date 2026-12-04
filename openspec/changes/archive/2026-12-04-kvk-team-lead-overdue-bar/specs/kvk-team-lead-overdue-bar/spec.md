## ADDED Requirements

### Requirement: The kvk team lead's workload bars draw overdue in KVK red

The kvk teamleider "Werkvoorraad per medewerker" SHALL draw the bar of a person with overdue cases in the kvk negative
token colour.

#### Scenario: A team member with an overdue case
- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** that person's bar is rgb 188, 63, 56, as on board kvk/LpTeamLead
