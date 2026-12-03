## ADDED Requirements

### Requirement: Recente bestanden shows the board's three files

The kvk-boards seed SHALL configure the Dashboard's Recente bestanden widget to show at most three items and no
"Show all" link, so the card lists the three files board kvk/Dashboard draws under its "Bestanden" header link.

#### Scenario: Three recent files
- **GIVEN** the kvk-boards seed
- **THEN** the Recente bestanden widget's content has `limit` 3 and `showAll` false
