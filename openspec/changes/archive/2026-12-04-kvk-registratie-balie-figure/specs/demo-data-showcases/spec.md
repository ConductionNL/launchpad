## ADDED Requirements

### Requirement: The kvk registratie start page counts the balie appointments of today
The kvk-boards seed's `registratie` title widget (board kvk/LpStart) MUST show the figures "zaken op mijn naam",
"afspraak balie", "termijnen deze week" and "vragen van het KCC" in that order, the balie figure counting today's
Pipelinq appointment bookings, and its summary MUST name the balie appointments first.

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded and one balie appointment is booked today
- WHEN sanne.verhoeven opens her start page
- THEN the second figure reads "1 afspraak balie"
- AND the sentence starts "Je hebt vandaag 1 afspraak aan de balie,"
