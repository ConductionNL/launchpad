## MODIFIED Requirements

### Requirement: REQ-DWB-007 A default tile is the brand's white logo on the brand's colour

A seeded brand tile MUST show the organisation's logo mark as a white SVG
(`tileIconType: 'url'`, a file under `img/` that exists), without the
payoff and without a wordmark, on the brand's primary colour, with white text.
The Conduction and Sendent logos are the brands' own files, unchanged in shape
and proportion: Conduction's white hex avatar from
identity.conduction.nl/downloads and the S of Sendent's "Primary logo, white"
from sendent.com/press-kit. Sendent publishes that logo only as a PNG whose S
is in colour, so the SVG carries that PNG as is, crops it to the S with its
viewBox and draws it through a filter that keeps each pixel's opacity and
paints it white. Every brand tile therefore shows a white glyph on its colour,
as on board LpToday:

| Tile | Icon | Background |
|---|---|---|
| Conduction | `img/conduction-logo-white.svg` | `#21468B` |
| Sendent | `img/sendent-mark-white.svg` | `#141B62` |
| Nextcloud | `img/nextcloud-white.svg` | `#0082C9` |

A seeded tile MUST NOT name a CSS icon class or an image that is not
shipped. An existing seeded tile that still carries a previous seed
(the Conduction or Sendent PNG, the earlier `conduction-white.svg`,
`sendent-white.svg` or `sendent-logo-white.svg`, or the `icon-nextcloud`
class) MUST be restyled on upgrade; a tile its owner changed is kept.

#### Scenario: Every seeded tile icon is a shipped white SVG
- **GIVEN** the default widget seeds
- **WHEN** each brand tile is read
- **THEN** its icon MUST be a `url` naming an SVG file that exists under `img/`, on the brand colour above, with `#ffffff` text

@e2e exclude covered by DashboardServiceWidgetSeedsTest::testEverySeededTileIconIsAShippedWhiteSvg (phpunit)

#### Scenario: An old seeded tile is restyled, an edited one is kept
- **GIVEN** a placement seeded with `icon-nextcloud` and one whose owner set their own icon
- **WHEN** the post-migration repair runs
- **THEN** the first MUST show `nextcloud-white.svg` on `#0082C9` and the second MUST be unchanged

@e2e exclude covered by RestyleSeededTilesTest::testEachBrandIsRestyledOnlyWhereAnOldSeedIsLeft (phpunit): each update sets the shipped white SVG on the brand colour and matches only a legacy seeded icon, so an icon the owner set stays

#### Scenario: The Sendent tile shows the mark without the wordmark
- **GIVEN** a start page seeded before this change, whose Sendent tile carries `sendent-logo-white.svg`
- **WHEN** the app upgrades
- **THEN** the tile MUST carry `sendent-mark-white.svg`, so the Conduction, Sendent and Nextcloud tiles all show a mark only

@e2e exclude covered by RestyleSeededTilesTest::testEachBrandIsRestyledOnlyWhereAnOldSeedIsLeft and ::testTheLegacyPatternsMatchWhatOlderVersionsSeeded (phpunit)

#### Scenario: The Sendent mark draws white
- **GIVEN** the shipped `img/sendent-mark-white.svg`, which embeds Sendent's press kit PNG
- **WHEN** a brand tile draws it on the Sendent colour
- **THEN** every pixel of the S MUST be white, with the PNG's own opacity, and no fill or stop colour in any brand tile icon MAY be another colour than white

@e2e exclude covered by DashboardServiceWidgetSeedsTest::testEverySeededTileIconIsAShippedWhiteSvg (phpunit): it fails when a brand tile icon names a colour other than white or embeds a picture without the filter that paints it white; the rendered tile is shown in the change's PR screenshot at 1440 wide
