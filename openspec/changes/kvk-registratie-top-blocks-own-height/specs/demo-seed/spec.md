## ADDED Requirements

### Requirement: The kvk registratie top blocks keep the height of their content
The kvk-boards seed SHALL set `content.sizeToContent: true` on the registratie page's Vandaag eerst, Mijn werkvoorraad
and Agenda cards, and `content.clear: true` on its "Snel naar" heading.

#### Scenario: Top aligned blocks of their own height
- **GIVEN** the kvk-boards seed
- **THEN** the three top cards of the registratie page keep their content's height
- **AND** the "Snel naar" heading starts below the tallest of them
