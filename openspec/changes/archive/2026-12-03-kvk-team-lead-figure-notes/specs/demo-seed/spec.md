## ADDED Requirements

### Requirement: The kvk team lead's band figures carry the board's second lines

The kvk-boards seed SHALL give the teamleider band figures the notes "+3 sinds vrijdag", "norm 5, vorige maand 3,9",
"2 al over tijd", "klok staat stil" and "3 inschrijvingen", in that order, each with an English text in
kvk-boards.en.json.

#### Scenario: Notes as on the board
- **GIVEN** the kvk-boards seed
- **THEN** the band figures' notes are those five texts in that order
- **AND** each note is a key of kvk-boards.en.json's strings
