## ADDED Requirements

### Requirement: The kvk registratie balie figure counts the viewer's own appointments
The kvk-boards seed's `registratie` title widget MUST count only today's balie appointments assigned to the viewer,
in the "afspraak balie" figure and in the summary count `appointments`; the team page keeps counting the office.

#### Scenario: Sanne has one of the office's nine appointments
- GIVEN the kvk example set books nine balie appointments today, one assigned to sanne.verhoeven
- WHEN sanne.verhoeven opens her start page
- THEN the second figure reads "1 afspraak balie"
- AND the sentence starts "Je hebt vandaag 1 afspraak aan de balie,"
- AND the team page still reads "9 afspraken balie vandaag"
