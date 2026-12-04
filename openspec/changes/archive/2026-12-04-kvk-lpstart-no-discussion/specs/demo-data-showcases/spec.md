## ADDED Requirements

### Requirement: A demo seed dashboard can switch its conversation off
A demo seed dashboard MAY carry `conversationEnabled` as a boolean; loading the seed MUST store it as the dashboard's
conversation switch (0 or 1). A dashboard without the key MUST keep its stored switch.

#### Scenario: the kvk registratie page shows no discussion
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the registratie page
- THEN no discussion section is drawn above the greeting band, as board kvk/LpStart
- AND the KCC page keeps its stored switch
