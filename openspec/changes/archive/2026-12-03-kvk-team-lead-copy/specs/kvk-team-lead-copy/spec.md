## MODIFIED Requirements

### Requirement: The KvK team lead page shows the board's copy
The kvk example set's teamleider page SHALL show the figure notes, header note and footnote of board kvk/LpTeamLead.

#### Scenario: Figure notes
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens the team lead start page
- THEN the figures read "+3 sinds vrijdag", "norm 5, vorige maand 3,9", "2 al over tijd", "klok staat stil" and "3 inschrijvingen" under their numbers

#### Scenario: Doorlooptijd notes
- GIVEN the same page
- THEN Doorlooptijd per zaaktype shows "werkdagen, afgesloten in november" beside its title and the board's footnote below
