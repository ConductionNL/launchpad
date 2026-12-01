## ADDED Requirements

### Requirement: The kvk registratie work queue rows carry a due mark
The kvk-boards seed's registratie page (board kvk/LpStart) MUST set `content.rowMark` on "Mijn werkvoorraad" to
`deadline` with its due column's variant rules, and MUST hide the column header and the overflow menu.

#### Scenario: an overdue case
- GIVEN the kvk-boards seed is loaded and a case assigned to sanne.verhoeven is past its deadline
- WHEN she opens her start page
- THEN its row in "Mijn werkvoorraad" starts with a bar in the error colour and the list shows no column header
