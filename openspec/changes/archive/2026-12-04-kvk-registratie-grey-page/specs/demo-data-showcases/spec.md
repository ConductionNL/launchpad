## ADDED Requirements

### Requirement: The kvk registratie start page sits on the KVK grey ground
The kvk-boards seed's `registratie` dashboard (board kvk/LpStart) MUST set `themeBackgroundColor` to `#efefef`.

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens her start page
- THEN the page below the band is KVK grey (rgb 239), as on the KCC dashboard
