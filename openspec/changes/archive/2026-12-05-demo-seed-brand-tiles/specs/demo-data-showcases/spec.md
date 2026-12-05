## ADDED Requirements

### Requirement: A demo seed can place the brand tiles
A tile of a seed's tile catalogue with `brand` set to `Conduction`, `Sendent` or `Nextcloud` MUST be placed as that
brand's tile of the default widget bundle: the brand's white logo on the brand's own colour, white text, linking to
the tile's `url`, icon only when the entry says `iconOnly`. Such a tile MUST NOT be added to the app catalogue. A tile
with an unknown brand MUST be placed as an ordinary launcher tile.

#### Scenario: The start page's brand tiles from a seed
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedWidgetsTest.php (brand tile is the bundle's brand tile)
- GIVEN a seed tile `nextcloud` with `brand: Nextcloud` and `url: https://nextcloud.com`
- WHEN a dashboard entry places it two columns wide with `iconOnly`
- THEN the placement is a tile with the Nextcloud logo on #0082C9, icon only, linking to https://nextcloud.com

### Requirement: The zuiddrecht seed's Today follows board LpToday
The zuiddrecht seed's "Today" dashboard MUST open with the title across the grid, then one row of three rows high with
the welcome banner (four columns), the Conduction, Sendent and Nextcloud tiles (two columns each, icon only) and the
weather (two columns). It MUST NOT place counter cards in the title row or an apps bar at the foot of the page.

#### Scenario: Loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedBoardWidgetsTest.php (the start page holds the whole working day)
- GIVEN an instance without demo data
- WHEN an administrator runs `occ launchpad:demo:load`
- THEN Pieter's "Today" shows the banner, the three brand tiles and the weather in its first row and no "My apps" heading

#### Scenario: The title row draws the house style's emblem and Sendent wears the work-text colour
@e2e exclude Unit: vitest TitleWidget.emblem.spec.js, phpunit TitlePlacementServiceTest (ground greeting keeps its emblem), DemoSeedWidgetsTest (brand tile wears the seed's colour token)
- GIVEN the zuiddrecht seed's Today, whose ground header sets `emblem: true`, and its Sendent tile with `colour: work-text`
- WHEN Pieter opens it in a house style that defines an emblem
- THEN the title row shows that emblem 52px high before "Vandaag", at its own width, and the Sendent tile sits on --sc-work-text
