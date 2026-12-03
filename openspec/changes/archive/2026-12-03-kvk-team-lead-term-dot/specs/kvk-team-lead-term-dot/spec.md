## ADDED Requirements

### Requirement: The team lead's Termijn column reads as a status line
The kvk teamleider "Termijnen in gevaar" Termijn column MUST set `widgetProps.marker: "dot"` and write an upcoming term
as its date with the month written out.

#### Scenario: A term in two days
- GIVEN an open case whose deadline is 3 December and today is 1 December
- WHEN ruud.hofstede opens the start page
- THEN its Termijn cell reads "3 december" in the warning tone, led by a dot
