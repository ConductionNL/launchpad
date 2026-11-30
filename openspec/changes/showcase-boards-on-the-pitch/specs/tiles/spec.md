# Delta: tiles

## MODIFIED Requirements

### Requirement: A tile can be an app tile with only its icon (REQ-ICT-001)

A tile placement with `content.iconOnly: true` SHALL render as an app tile: a block in the tile's colour that fills
its grid cell (one column by two rows on the LpDemo and LpIntranet boards: 141 x 120 px at 1920, 100 x 120 px at 1440),
with the tile's icon in the tile's text colour (white by default, app-tile-widget REQ-APPTILE-005) at 48 px, at most
about half the tile's shorter side, and no printed label, card, header or padding around it. On a phone (640 px and
narrower) the tile SHALL be a square (LpMobiel); on a dashboard that fills the screen its cell is square (LpVandaag). The tile's title SHALL be its
accessible name and its tooltip. In edit mode the tile SHALL have its own drag handle and widget menu and SHALL move and
resize like any widget. With `content.pinned: true` it SHALL show a pin at the top left. The marks SHALL be decorative
(`aria-hidden`); what they say SHALL be part of the accessible name ("Zaaksysteem, 14 open", "Raadsinformatie,
storing").

#### Scenario: Six app tiles under Mijn apps

- **GIVEN** Pieter's dashboard holds a section heading "Mijn apps" and six icon-only tiles with the default text colour
- **WHEN** he opens the dashboard
- **THEN** each tile fills its cell in its colour with a white icon and no visible name
- **AND** hovering Zaaksysteem shows the tooltip "Zaaksysteem", and a screen reader reads its name

#### Scenario: Four tiles per row on a phone

- **GIVEN** the same dashboard at 390 px wide
- **WHEN** it renders
- **THEN** the app tiles stand four to a row

#### Scenario: Tiles on the grid pitch

- **GIVEN** the De Linden showcase at 1920 px wide, with three tiles one column by two rows under "Snel naar"
- **WHEN** it renders
- **THEN** each tile is 141 x 120 px, the height of the counters beside the title
