# Proposal: sendent-tile-mark-only

## Why

The default start page's top row shows three brand tiles. The Conduction and Nextcloud tiles show only their mark,
the Sendent tile showed Sendent's whole primary logo: the S and the "sendent." wordmark. The board (LpToday: "alleen
het pictogram, de naam is de tooltip") and Ruben (4 Dec) want the three tiles alike: the mark only.

## What

- A new asset `img/sendent-mark-white.svg`: the same press kit PNG as `sendent-logo-white.svg`, pixels unchanged,
  cropped by its viewBox to the S (x 0 to 26 of 189).
- The Sendent seed (`SeedTileBrands::BRANDS`) and the tile form's brand defaults (`tileMode.js`) use it.
- `sendent-logo-white.svg` becomes a previous seed: `RestyleSeededTiles` moves a Sendent tile that still carries it to
  the mark on upgrade; a tile whose owner picked another icon is kept. The file stays shipped (the more menu footer
  uses the wordmark).
