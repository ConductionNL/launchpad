# Delta: default-widget-bundle

## MODIFIED Requirements

### Requirement: REQ-DWB-007 A default tile is the brand's white logo on the brand's colour

A seeded brand tile MUST show the organisation's logo mark as a white SVG
(`tileIconType: 'url'`, a file under `img/` that exists), without the
payoff and without a wordmark, on the brand's primary colour, with white text.
The Conduction and Sendent logos are the brands' own files, unchanged in shape,
colour and proportion: Conduction's white hex avatar from
identity.conduction.nl/downloads and the S of Sendent's "Primary logo, white"
from sendent.com/press-kit (published only as a PNG, so the SVG carries that
PNG as is and crops it to the S with its viewBox):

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

#### Scenario: The Sendent tile shows the mark without the wordmark
- **GIVEN** a start page seeded before this change, whose Sendent tile carries `sendent-logo-white.svg`
- **WHEN** the app upgrades
- **THEN** the tile MUST carry `sendent-mark-white.svg`, so the Conduction, Sendent and Nextcloud tiles all show a mark only
