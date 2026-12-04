## ADDED Requirements

### Requirement: The kvk KCC page lists draw no column header
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.hideHeader: true` on its object lists, so the
rows start under the card title as the board draws them; the column names stay available to screen readers.

#### Scenario: a KCC colleague opens the page
- GIVEN the kvk-boards seed is loaded
- WHEN esmee.vos opens her start page
- THEN "Mijn werk" and "Vragen van het KCC" show no visible column header row
