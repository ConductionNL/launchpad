## ADDED Requirements

### Requirement: the kvk team lead's Termijnen in gevaar rows read as on the board

The kvk teamleider "Termijnen in gevaar" list MUST NOT mark unread rows.

#### Scenario: An unread case in Termijnen in gevaar
- GIVEN the kvk example set's teamleider page and a case unread for the team lead
- WHEN the row draws
- THEN no dot precedes the case title and the Onderneming, KVK-nummer and Behandelaar cells are regular weight, as kvk/LpTeamLead
