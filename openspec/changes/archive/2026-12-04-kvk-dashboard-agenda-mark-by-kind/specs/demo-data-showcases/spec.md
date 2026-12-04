## ADDED Requirements

### Requirement: The kvk Dashboard agenda colours appointments by kind
The kvk seed SHALL colour the `kcc` Agenda bars by the event's place: "balie" magenta, "telefonisch" orange, others the
default.

#### Scenario: a counter appointment
- GIVEN Sanne has an appointment at "balie 2" today
- WHEN the kvk Dashboard renders
- THEN its Agenda bar is #aa418c

#### Scenario: a call back
- GIVEN Sanne has an appointment with place "telefonisch"
- THEN its Agenda bar is #f56600
