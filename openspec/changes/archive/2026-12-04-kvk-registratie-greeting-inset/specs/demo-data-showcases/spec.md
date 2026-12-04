## ADDED Requirements

### Requirement: The kvk registratie greeting sits at the board's inset
The kvk-boards seed's `registratie` title placement (board kvk/LpStart) MUST set `content.inlineInset` to 16.

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens her start page
- THEN the greeting and the figures under it start 16px inside the band, as on the board
