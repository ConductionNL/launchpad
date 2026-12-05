# Proposal: Brand tiles in a demo seed, and the Today top row of board LpToday

## Why
Board LpToday (Zuiddrecht, and Baarn through its house style) opens the start page with one row of three rows high:
the welcome banner (four columns), the Conduction, Sendent and Nextcloud tiles (two columns each, icon only) and the
weather. The default start page already draws that row (REQ-DWB-008), but the zuiddrecht demo seed still placed the
older top (greeting header with two counter cards) and closed the page with a "My apps" / "Collaborate" tile bar the
board no longer draws. A seed could not place the brand tiles at all: its tile catalogue only knows theme-token colours
and mdi glyphs, while the brand tiles carry their own logo and colour.

## What changes
- A seed tile may carry `brand` (`Conduction`, `Sendent` or `Nextcloud`): it is placed as the default bundle's brand
  tile (the brand's white logo from `img/` on the brand's own colour, SeedTileBrands), with the seed's name and address.
  Brand tiles stay out of the app catalogue: they open the vendor's site, not an app of the organisation.
- The zuiddrecht seed's "Today" follows the board: the title across the grid (date and week, no greeting), then the
  welcome banner (organisation as kicker, greeting, "What needs attention today is below."), the three brand tiles and
  the weather in one row of three rows high; the counter cards and the apps bar at the foot are gone. Everything below
  moves down three rows, unchanged.

## Impact
Generic: any seed can place brand tiles. Only the zuiddrecht seed changes, toward its own board (LpToday), which the
Baarn house style measures too. No schema change; `occ launchpad:demo:load` rewrites the same rows (fixed uuids).
