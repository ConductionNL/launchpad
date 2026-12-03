## ADDED Requirements

### Requirement: The team lead's Behandelaar column shows a plain name
The kvk teamleider "Termijnen in gevaar" Behandelaar column MUST set `widgetProps.picture: false`.

#### Scenario: A case held by Iris Brouwer
- GIVEN an open case at risk assigned to iris.brouwer
- WHEN ruud.hofstede opens the start page
- THEN its Behandelaar cell reads "Iris Brouwer" without an initials badge
