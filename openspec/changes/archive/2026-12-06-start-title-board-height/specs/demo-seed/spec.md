# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Start dashboard's title sits at the board's height
The zuiddrecht seed's Start dashboard title widget MUST move its text 16px up in its cell and MUST put 6px between
the title and its line.

#### Scenario: The title options are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's title widget content is read
- THEN `blockOffset` is -16 and `textGap` is 6
