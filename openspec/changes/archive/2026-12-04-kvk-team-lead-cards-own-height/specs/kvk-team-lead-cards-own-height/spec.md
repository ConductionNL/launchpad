## ADDED Requirements

### Requirement: The team lead's cards keep the height of their content
Every card below the title band on the kvk teamleider start page MUST set `content.sizeToContent: true`, so outside
edit mode each card is as tall as its content and the cards under it pack upward.

#### Scenario: Doorlooptijd is shorter than Werkvoorraad
- GIVEN the teamleider start page, where Doorlooptijd per zaaktype lists fewer rows than Werkvoorraad per medewerker
- WHEN ruud.hofstede opens the start page
- THEN Doorlooptijd per zaaktype ends below its footnote instead of stretching to the height of Werkvoorraad

#### Scenario: Termijnen in gevaar shows all six rows
- GIVEN six open cases whose deadline falls within seven days
- WHEN ruud.hofstede opens the start page
- THEN Termijnen in gevaar shows all six rows without cutting off the last one
