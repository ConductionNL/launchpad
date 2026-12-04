## ADDED Requirements

### Requirement: The kvk KCC page lists draw the board's stacked rows
The kvk-boards seed's `kcc` page (board kvk/Dashboard) MUST draw "Mijn werk" and "Vragen van het KCC" with
`rowTitle: "plain"` and one column whose secondary line is the row's meta line, and MUST NOT draw a due column; the
row mark carries the due state.

#### Scenario: a KCC question taken by phone this morning
- GIVEN the kvk-boards seed is loaded and a ticket assigned to sanne.verhoeven came in by phone today at 09:14
- WHEN she opens the KCC page
- THEN its row shows the title in the main text colour without an underline and under it "telefoon · 09:14" followed
  by the handover note, and no deadline column

#### Scenario: a case without a deadline
- GIVEN a case assigned to sanne.verhoeven has no deadline
- WHEN she opens the KCC page
- THEN its row in "Mijn werk" reads its identifier alone, without a trailing separator
