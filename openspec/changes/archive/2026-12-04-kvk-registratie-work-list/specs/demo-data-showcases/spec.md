## ADDED Requirements

### Requirement: The kvk registratie work list draws the board's plain rows
The kvk-boards seed's `registratie` page (board kvk/LpStart) MUST draw "Mijn werkvoorraad" with `rowTitle: "plain"`,
one column whose secondary line is the row's meta line, at most four rows, no pager and no create button.

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded and sanne.verhoeven has open cases with a deadline
- WHEN she opens her start page
- THEN "Mijn werkvoorraad" shows at most four rows, each with a dark title and under it "<identifier> · termijn <date>"
- AND the list shows no due column, no pager and no "Toevoegen" button
