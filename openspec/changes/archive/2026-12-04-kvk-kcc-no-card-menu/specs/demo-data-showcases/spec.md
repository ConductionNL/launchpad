## ADDED Requirements

### Requirement: The kvk KCC page cards carry no overflow menu
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.showActions: false` on every card, so a card
header holds only its title, icon and header link, as the board draws it.

#### Scenario: a KCC colleague opens the page
- GIVEN the kvk-boards seed is loaded
- WHEN esmee.vos opens her start page
- THEN no card shows the overflow (three dots) menu outside edit mode
