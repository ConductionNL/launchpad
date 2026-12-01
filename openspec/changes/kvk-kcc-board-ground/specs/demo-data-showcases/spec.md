## ADDED Requirements

### Requirement: A demo seed dashboard can set its background colour
A demo seed dashboard MAY carry `themeBackgroundColor` as a `#rrggbb` (or `#rgb`) colour; loading the seed MUST store it
as the dashboard's look background. A dashboard without the key MUST keep its stored background.

#### Scenario: the kvk KCC page draws its grey ground
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN the page region is #efefef, as board kvk/Dashboard
- AND the "Vandaag" page follows the theme
