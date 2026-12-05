## MODIFIED Requirements

### Requirement: Upcoming deadlines on the kvk team lead page are KVK orange

The kvk example set's teamleider "Termijnen in gevaar" placement SHALL draw its warning deadlines and their dots in
`--kvk-basis-color-warning-color-default`.

#### Scenario: A deadline within the week
- **GIVEN** a case whose deadline is between tomorrow and seven days ahead
- **WHEN** ruud.hofstede opens his start page
- **THEN** its Termijn cell and dot are KVK orange (rgb 245, 102, 0)
