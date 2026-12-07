# live-data-tile-widget Delta

## ADDED Requirements

### Requirement: A live tile can draw its caption inside the card (REQ-LIVETILE-021)

A live tile with `content.caption: true` MUST draw, for a card without a title row, its title on one line with a green
"live" mark at the end while the reading is fresh (no mark on a last known value), the value with the unit of
`format.suffix` set smaller beside the number, and a source line under it: the host it reads and its interval
("kcc-api.zuiddrecht.nl · every 60 s"; a connector source names only the interval). The form MUST offer it and MUST
persist `caption` only when it is on, so a tile saved without it is stored as it was.

#### Scenario: LpDemoKcc waiting time

- **GIVEN** a live tile `{ label: "Wachttijd", url: "https://kcc-api.zuiddrecht.nl/wachttijd", refresh: 60, format: { suffix: " min" }, caption: true }` reading 4
- **WHEN** the widget renders
- **THEN** the card shows "Wachttijd" with "live" at the right, "4" with "min" beside it, and "kcc-api.zuiddrecht.nl · every 60 s" under it

#### Scenario: Last known value

- **GIVEN** the same tile whose source failed after an earlier reading
- **WHEN** the widget renders the stale reading
- **THEN** the "live" mark is gone and the tile says it shows the last known value
