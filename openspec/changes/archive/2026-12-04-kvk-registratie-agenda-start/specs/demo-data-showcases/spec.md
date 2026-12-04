## ADDED Requirements

### Requirement: The kvk registratie Agenda shows start times
The kvk-boards seed's registratie page MUST set the Agenda's `agendaLayout` to `start`, MUST NOT give Vandaag eerst a
second heading in its content, and MUST hide the team strip's overflow menu.

#### Scenario: a meeting at half past nine
- GIVEN the kvk-boards seed is loaded and sanne.verhoeven has a meeting today at 09:30
- WHEN she opens her start page
- THEN the Agenda row starts with "09:30" in the time column, without an end time
