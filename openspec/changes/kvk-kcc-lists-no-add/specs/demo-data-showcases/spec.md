## ADDED Requirements

### Requirement: The kvk KCC page lists draw no Add button
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.allowCreate: false` on Mijn werk and Vragen van
het KCC.

#### Scenario: Sanne opens the KCC page
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN neither list shows an Add button
