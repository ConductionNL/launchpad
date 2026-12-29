# lpvandaag-start-page delta

## ADDED Requirements

### Requirement: The Vandaag board's widgets carry their own menu actions

The Vandaag board in the demo seed (`data/demo-seed/conduction-boards.json`) and in the Conduction template
(`data/templates/conduction.json`) SHALL give its widgets these reader-menu actions, with Dutch and English labels:
"Uren deze week" Uren boeken, Timer starten and Dag afsluiten; "Klanttickets" Nieuw verzoek; "Leads" Nieuwe lead;
"Issues" Issue melden; "Omgevingen" Storingen bekijken; the calendar widget titled "Vandaag" Vandaag (an event action,
`cn-calendar-widget:today`, which the calendar handles by returning to today) and Nieuwe afspraak; "Mail" Nieuwe mail.
Until the target apps offer the deep link an action names, the action SHALL open the page that exists today.

#### Scenario: The Vandaag board carries the actions
- GIVEN the seeded Vandaag board and the Conduction template
- WHEN a reader opens each widget's menu
- THEN it lists the actions above, in that order, in the reader's language

#### Scenario: Vandaag jumps the calendar back to today
- GIVEN the calendar widget titled "Vandaag" on a board left open since yesterday
- WHEN the reader chooses "Vandaag" in its menu
- THEN the calendar shows today
