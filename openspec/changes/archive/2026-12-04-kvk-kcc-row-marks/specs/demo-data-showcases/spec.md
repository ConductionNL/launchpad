## ADDED Requirements

### Requirement: The kvk KCC page list rows carry a due mark
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.rowMark` on its object lists to the date field
their due column reads, with that column's variant rules.

#### Scenario: an overdue KCC question
- GIVEN the kvk-boards seed is loaded and a ticket assigned to esmee.vos is past its callback time
- WHEN she opens her start page
- THEN its row in "Vragen van het KCC" starts with a bar in the error colour
