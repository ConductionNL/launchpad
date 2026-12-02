## ADDED Requirements

### Requirement: The kvk KCC Agenda draws as a marked list
The kvk-boards seed MUST configure the KCC page's Agenda with `agendaLayout: "marked"`.

#### Scenario: the KCC Agenda beside Mijn werk
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN each Agenda row reads "<start> <title>" with its place below, after a bar at the row's start, as board kvk/Dashboard
