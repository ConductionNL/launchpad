## ADDED Requirements

### Requirement: The team lead's Zaak cell names the case type
The kvk teamleider "Termijnen in gevaar" list MUST extend `caseType` and draw its Zaak column from
`caseType.title`, falling back to the case title.

#### Scenario: A case at risk
- GIVEN an open annual-accounts case for Kwakkel Advies B.V. due within a week
- WHEN ruud.hofstede opens the start page
- THEN its Zaak cell shows "Deponering jaarrekening" in bold with the case number muted under it, and the company stays in the Onderneming column

#### Scenario: The case type is not inlined
- GIVEN a row whose case type could not be extended
- WHEN the list renders
- THEN the Zaak cell shows the case title
