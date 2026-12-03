## ADDED Requirements

### Requirement: The kvk Dashboard's sentence counts the reader's desk appointments today

The kvk demo seed's Dashboard header SHALL say how many cases are on the reader's name, how many desk appointments the
reader has today, and how many of the reader's deadlines fall this week.

#### Scenario: Sanne has one desk appointment
- GIVEN the kvk seed and example sets, with one confirmed desk appointment for Sanne Verhoeven today at 11:00
- WHEN Sanne opens the Dashboard
- THEN its sentence reads "Vandaag staan er 7 zaken op jouw naam, 1 afspraak aan de balie en 2 termijnen lopen deze week af."
