## ADDED Requirements

### Requirement: The kvk KCC page lists have no pager
The kvk-boards seed's kcc page MUST set `content.pager` to false on its object lists.

#### Scenario: more KCC questions than the list shows
- GIVEN the kvk-boards seed is loaded and esmee.vos has 5 open KCC questions
- WHEN she opens her start page
- THEN "Vragen van het KCC" shows its first rows and no pager
